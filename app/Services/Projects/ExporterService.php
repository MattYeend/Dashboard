<?php

declare(strict_types=1);

namespace App\Services\Projects;

use App\Models\Log;
use App\Models\Project;
use App\Services\AuditLogService;
use DateTimeInterface;
use Illuminate\Support\Facades\Auth;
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
        'code',
        'name',
        'description',
        'owner_id',
        'company_id',
        'start_date',
        'due_date',
        'completed_at',
        'budget_hours',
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
     * Stream all matching projects as a CSV download.
     *
     * @param  array<string, mixed>  $filters
     */
    public function export(array $filters): StreamedResponse
    {
        $query = Project::query();

        $trashed = $filters['trashed'] ?? null;

        if ($trashed === 'with') {
            $query->withTrashed();
        } elseif ($trashed === 'only') {
            $query->onlyTrashed();
        }

        $query = $this->filterService->applySearch($query, $filters['search'] ?? null);

        $this->auditLogService->record(
            Log::ACTION_EXPORT_PROJECT,
            Auth::user(),
            null,
            ['filters' => $filters, 'count' => (clone $query)->count()],
        );

        $callback = function () use ($query): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, self::COLUMNS);

            $query->orderBy('id')->chunk(500, function ($projects) use ($handle): void {
                foreach ($projects as $project) {
                    $row = array_map(
                        fn (string $column): mixed => $this->sanitiseCell($this->cell($project->getAttribute($column))),
                        self::COLUMNS,
                    );

                    fputcsv($handle, $row);
                }
            });

            fclose($handle);
        };

        return response()->streamDownload(
            $callback,
            'projects-'.now()->format('Y-m-d-His').'.csv',
            ['Content-Type' => 'text/csv']
        );
    }

    /**
     * Convert date values to plain strings.
     */
    private function cell(mixed $value): mixed
    {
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
