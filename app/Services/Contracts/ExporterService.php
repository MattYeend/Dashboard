<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Models\Contract;
use App\Models\Log;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\TrashFilterService;
use Illuminate\Database\Eloquent\Collection;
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
        'contract_number',
        'contractable_type',
        'contractable_id',
        'title',
        'description',
        'owner_id',
        'start_date',
        'end_date',
        'renewal_date',
        'notice_period_days',
        'auto_renews',
        'renewal_term_months',
        'value',
        'currency',
        'billing_frequency',
        'signed_at',
        'terminated_at',
        'termination_reason',
        'status_id',
        'created_at',
    ];

    /**
     * Inject the required services into the exporter service.
     */
    public function __construct(
        protected readonly AuditLogService $auditLogService,
        protected readonly FilterService $filterService,
        protected readonly TrashFilterService $trashFilterService,
        protected readonly ContractableTypeRegistryService $registry,
    ) {}

    /**
     * Stream all matching contracts as a CSV download.
     *
     * @param  array<string, mixed>  $filters
     */
    public function export(
        array $filters,
        User $actor
    ): StreamedResponse {
        $query = $this->filterService->applyAll(Contract::query(), $filters);
        $query = $this->trashFilterService->applyFilter($query, $filters['trashed'] ?? null);

        $this->auditLogService->record(
            Log::ACTION_EXPORT_CONTRACT,
            $actor,
            null,
            ['filters' => $filters, 'count' => (clone $query)->count()],
        );

        $callback = function () use ($query): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, self::COLUMNS);

            $query->orderBy('id')->chunk(500, function (Collection $contracts) use ($handle): void {
                /** @var Collection<int, Contract> $contracts */
                foreach ($contracts as $contract) {
                    $row = $contract->only(self::COLUMNS);

                    // Short keys, plain dates and 1 or 0, so a re-import
                    // reads the values back unchanged.
                    $row['contractable_type'] = $this->registry->keyForModel($contract->contractable_type);
                    $row['auto_renews'] = $contract->auto_renews ? 1 : 0;

                    foreach (['start_date', 'end_date', 'renewal_date', 'signed_at'] as $column) {
                        $row[$column] = $contract->getAttribute($column)?->format('Y-m-d');
                    }

                    fputcsv($handle, array_map($this->sanitiseCell(...), $row));
                }
            });

            fclose($handle);
        };

        return response()->streamDownload(
            $callback,
            'contracts-'.now()->format('Y-m-d-His').'.csv',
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
