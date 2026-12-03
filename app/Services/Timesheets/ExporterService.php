<?php

declare(strict_types=1);

namespace App\Services\Timesheets;

use App\Models\Log;
use App\Models\Timesheet;
use App\Models\User;
use App\Services\AuditLogService;
use DateTimeInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExporterService
{
    /**
     * Columns written to the CSV, in order.
     *
     * @var array<int, string>
     */
    public const COLUMNS = [
        'id',
        'user_id',
        'week_start',
        'total_minutes',
        'submitted_at',
        'approved_at',
        'approved_by',
        'rejected_at',
        'rejection_reason',
        'status_id',
        'created_at',
    ];

    /**
     * Inject the required services into the exporter service.
     */
    public function __construct(
        protected readonly AuditLogService $auditLogService,
        protected readonly FilterService $filterService,
    ) {}

    /**
     * Stream all matching timesheets the user can see as a CSV download.
     *
     * @param  array<string, mixed>  $filters
     */
    public function export(User $actor, array $filters): StreamedResponse
    {
        $query = $this->filterService->applyVisibility(Timesheet::query(), $actor);

        $trashed = $filters['trashed'] ?? null;

        if ($trashed === 'with') {
            $query->withTrashed();
        } elseif ($trashed === 'only') {
            $query->onlyTrashed();
        }

        $query = $this->filterService->applySearch($query, $filters['search'] ?? null);

        $this->auditLogService->record(
            Log::ACTION_EXPORT_TIMESHEET,
            $actor,
            null,
            ['filters' => $filters, 'count' => (clone $query)->count()],
        );

        $callback = function () use ($query): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, self::COLUMNS);

            $query->orderBy('id')->chunk(500, function ($timesheets) use ($handle): void {
                foreach ($timesheets as $timesheet) {
                    $row = array_map(
                        fn (string $column): mixed => $this->sanitiseCell($this->cell($timesheet, $column)),
                        self::COLUMNS,
                    );

                    fputcsv($handle, $row);
                }
            });

            fclose($handle);
        };

        return response()->streamDownload(
            $callback,
            'timesheets-'.now()->format('Y-m-d-His').'.csv',
            ['Content-Type' => 'text/csv']
        );
    }

    /**
     * The value of one column as a plain CSV value.
     */
    private function cell(Timesheet $timesheet, string $column): mixed
    {
        if ($column === 'week_start') {
            return $timesheet->week_start->format('Y-m-d');
        }

        $value = $timesheet->getAttribute($column);

        return $value instanceof DateTimeInterface ? $value->format('Y-m-d H:i:s') : $value;
    }

    /**
     * Neutralise spreadsheet formula injection by prefixing risky cells.
     */
    private function sanitiseCell(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        return in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)
            ? "'".$value
            : $value;
    }
}
