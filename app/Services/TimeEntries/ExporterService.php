<?php

declare(strict_types=1);

namespace App\Services\TimeEntries;

use App\Models\Log;
use App\Models\TimeEntry;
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
        'timesheet_id',
        'timeable_type',
        'timeable_id',
        'entry_date',
        'duration_minutes',
        'description',
        'is_billable',
        'started_at',
        'ended_at',
        'created_at',
    ];

    /**
     * Inject the required services into the exporter service.
     */
    public function __construct(
        protected readonly AuditLogService $auditLogService,
        protected readonly FilterService $filterService,
        protected readonly TimeableTypeRegistryService $timeableRegistry,
    ) {}

    /**
     * Stream all matching time entries the user can see as a CSV download.
     *
     * @param  array<string, mixed>  $filters
     */
    public function export(User $actor, array $filters): StreamedResponse
    {
        $query = $this->filterService->applyAll(TimeEntry::query(), $filters, $actor);

        $trashed = $filters['trashed'] ?? null;

        if ($trashed === 'with') {
            $query->withTrashed();
        } elseif ($trashed === 'only') {
            $query->onlyTrashed();
        }

        $this->auditLogService->record(
            Log::ACTION_EXPORT_TIME_ENTRY,
            $actor,
            null,
            ['filters' => $filters, 'count' => (clone $query)->count()],
        );

        $callback = function () use ($query): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, self::COLUMNS);

            $query->orderBy('id')->chunk(500, function ($timeEntries) use ($handle): void {
                foreach ($timeEntries as $timeEntry) {
                    $row = array_map(
                        fn (string $column): mixed => $this->sanitiseCell($this->cell($timeEntry, $column)),
                        self::COLUMNS,
                    );

                    fputcsv($handle, $row);
                }
            });

            fclose($handle);
        };

        return response()->streamDownload(
            $callback,
            'time-entries-'.now()->format('Y-m-d-His').'.csv',
            ['Content-Type' => 'text/csv']
        );
    }

    /**
     * The value of one column as a plain CSV value.
     */
    private function cell(TimeEntry $timeEntry, string $column): mixed
    {
        return match ($column) {
            'entry_date' => $timeEntry->entry_date->format('Y-m-d'),
            'timeable_type' => $this->timeableRegistry->keyFor($timeEntry->timeable_type) ?? '',
            'is_billable' => $timeEntry->is_billable ? '1' : '0',
            default => $this->plainValue($timeEntry->getAttribute($column)),
        };
    }

    /**
     * Turn dates into strings, leave everything else as it is.
     */
    private function plainValue(mixed $value): mixed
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
