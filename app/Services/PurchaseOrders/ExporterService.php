<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Models\Log;
use App\Models\PurchaseOrder;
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
        'po_number',
        'supplier_id',
        'title',
        'buyer_id',
        'description',
        'notes',
        'terms',
        'currency',
        'subtotal',
        'discount_amount',
        'tax_amount',
        'total_amount',
        'ordered_at',
        'expected_at',
        'sent_at',
        'received_at',
        'cancelled_at',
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
    ) {}

    /**
     * Stream all matching purchase orders as a CSV download.
     *
     * @param  array<string, mixed>  $filters
     */
    public function export(array $filters, User $actor): StreamedResponse
    {
        $query = $this->filterService->applyAll(PurchaseOrder::query(), $filters);
        $query = $this->trashFilterService->applyFilter($query, $filters['trashed'] ?? null);

        $this->auditLogService->record(
            Log::ACTION_EXPORT_PURCHASE_ORDER,
            $actor,
            null,
            ['filters' => $filters, 'count' => (clone $query)->count()],
        );

        $callback = function () use ($query): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, self::COLUMNS);

            $query->orderBy('id')->chunk(500, function (Collection $purchaseOrders) use ($handle): void {
                /** @var Collection<int, PurchaseOrder> $purchaseOrders */
                foreach ($purchaseOrders as $purchaseOrder) {
                    $row = $purchaseOrder->only(self::COLUMNS);

                    // Plain dates, so a re-import reads them back unchanged.
                    $row['ordered_at'] = $purchaseOrder->ordered_at?->format('Y-m-d');
                    $row['expected_at'] = $purchaseOrder->expected_at?->format('Y-m-d');

                    fputcsv($handle, array_map($this->sanitiseCell(...), $row));
                }
            });

            fclose($handle);
        };

        return response()->streamDownload(
            $callback,
            'purchase-orders-'.now()->format('Y-m-d-His').'.csv',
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
