<?php

declare(strict_types=1);

namespace App\Services\ContractStatuses;

use App\Models\ContractStatus;
use App\Models\Log;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\TrashFilterService;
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
        'title',
        'description',
        'background_colour',
        'text_colour',
        'system_key',
        'created_by',
        'created_at',
    ];

    /**
     * Inject the required services into the exporter service.
     */
    public function __construct(
        protected readonly AuditLogService $auditLogService,
        protected readonly FilterService $filterService,
        protected readonly TrashFilterService $trashFilterService,
    ) {}

    /**
     * Stream all matching contract statuses as a CSV download.
     *
     * @param  array<string, mixed>  $filters
     */
    public function export(
        array $filters, 
        User $actor
        ): StreamedResponse
    {
        $query = ContractStatus::query();

        $trashed = $filters['trashed'] ?? null;

        $query = $this->filterService->applyAll($query, $filters);
        $query = $this->trashFilterService->applyFilter($query, is_string($trashed) ? $trashed : null);

        $this->auditLogService->record(
            Log::ACTION_EXPORT_CONTRACT_STATUS,
            $actor,
            null,
            ['filters' => $filters, 'count' => (clone $query)->count()],
        );

        $callback = function () use ($query): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, self::COLUMNS);

            $query->orderBy('id')->chunk(500, function ($contractStatuses) use ($handle): void {
                foreach ($contractStatuses as $contractStatus) {
                    $row = $contractStatus->only(self::COLUMNS);

                    fputcsv($handle, array_map($this->sanitiseCell(...), $row));
                }
            });

            fclose($handle);
        };

        return response()->streamDownload(
            $callback,
            'contract-statuses-'.now()->format('Y-m-d-His').'.csv',
            ['Content-Type' => 'text/csv']
        );
    }

    /**
     * Neutralise spreadsheet formula injection in a single cell.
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