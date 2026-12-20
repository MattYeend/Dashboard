<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrderItems;

use App\Models\Log;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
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
        'purchase_order_id',
        'product_id',
        'position',
        'name',
        'description',
        'unit',
        'quantity',
        'unit_price',
        'tax_rate',
        'quantity_received',
        'line_total',
        'line_tax',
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
     * Stream the lines of a purchase order as a CSV download.
     *
     * @param  array<string, mixed>  $filters
     */
    public function export(User $actor, PurchaseOrder $purchaseOrder, array $filters): StreamedResponse
    {
        $query = PurchaseOrderItem::query()->where('purchase_order_id', $purchaseOrder->id);

        $trashed = $filters['trashed'] ?? null;

        if ($trashed === 'with') {
            $query->withTrashed();
        } elseif ($trashed === 'only') {
            $query->onlyTrashed();
        }

        $query = $this->filterService->applySearch($query, $filters['search'] ?? null);

        $this->auditLogService->record(
            Log::ACTION_EXPORT_PURCHASE_ORDER_ITEM,
            $actor,
            null,
            [
                'purchase_order_id' => $purchaseOrder->id,
                'filters' => $filters,
                'count' => (clone $query)->count(),
            ],
        );

        $callback = function () use ($query): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, self::COLUMNS);

            $query->orderBy('position')->orderBy('id')->chunk(500, function ($items) use ($handle): void {
                foreach ($items as $purchaseOrderItem) {
                    $row = array_map(
                        fn (string $column): mixed => $this->sanitiseCell($this->cell($purchaseOrderItem, $column)),
                        self::COLUMNS,
                    );

                    fputcsv($handle, $row);
                }
            });

            fclose($handle);
        };

        return response()->streamDownload(
            $callback,
            'purchase-order-items-'.now()->format('Y-m-d-His').'.csv',
            ['Content-Type' => 'text/csv']
        );
    }

    /**
     * The value of one column as a plain CSV value.
     */
    private function cell(PurchaseOrderItem $purchaseOrderItem, string $column): mixed
    {
        $value = $purchaseOrderItem->getAttribute($column);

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
