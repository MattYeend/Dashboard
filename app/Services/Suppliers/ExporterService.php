<?php

declare(strict_types=1);

namespace App\Services\Suppliers;

use App\Models\Log;
use App\Models\Supplier;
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
        'supplier_number',
        'name',
        'email',
        'phone',
        'website',
        'vat_number',
        'registration_number',
        'account_reference',
        'payment_terms_days',
        'currency',
        'account_manager_id',
        'is_active',
        'notes',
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
     * Stream all matching suppliers as a CSV download.
     *
     * @param  array<string, mixed>  $filters
     */
    public function export(array $filters, User $actor): StreamedResponse
    {
        $query = $this->filterService->applySearch(Supplier::query(), $filters['search'] ?? null);
        $query = $this->trashFilterService->applyFilter($query, $filters['trashed'] ?? null);

        $this->auditLogService->record(
            Log::ACTION_EXPORT_SUPPLIER,
            $actor,
            null,
            ['filters' => $filters, 'count' => (clone $query)->count()],
        );

        $callback = function () use ($query): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, self::COLUMNS);

            $query->orderBy('id')->chunk(500, function ($suppliers) use ($handle): void {
                foreach ($suppliers as $supplier) {
                    $row = $supplier->only(self::COLUMNS);

                    // Written as 1 or 0, so a re-import keeps inactive rows inactive.
                    $row['is_active'] = $supplier->getAttribute('is_active') ? '1' : '0';

                    fputcsv($handle, array_map($this->sanitiseCell(...), $row));
                }
            });

            fclose($handle);
        };

        return response()->streamDownload(
            $callback,
            'suppliers-'.now()->format('Y-m-d-His').'.csv',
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
