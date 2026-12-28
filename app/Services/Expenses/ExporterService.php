<?php

declare(strict_types=1);

namespace App\Services\Expenses;

use App\Models\Expense;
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
        'reference',
        'user_id',
        'description',
        'category',
        'supplier_id',
        'purchase_order_id',
        'incurred_on',
        'amount',
        'tax_amount',
        'total_amount',
        'currency',
        'payment_method',
        'is_reimbursable',
        'submitted_at',
        'approved_at',
        'approved_by',
        'rejected_at',
        'rejection_reason',
        'reimbursed_at',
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
     * Stream all matching expenses as a CSV download.
     *
     * @param  array<string, mixed>  $filters
     */
    public function export(
        array $filters,
        User $actor
    ): StreamedResponse {
        $query = $this->filterService->applyAll(Expense::query(), $filters);
        $query = $this->trashFilterService->applyFilter($query, $filters['trashed'] ?? null);

        $this->auditLogService->record(
            Log::ACTION_EXPORT_EXPENSE,
            $actor,
            null,
            ['filters' => $filters, 'count' => (clone $query)->count()],
        );

        $callback = function () use ($query): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, self::COLUMNS);

            $query->orderBy('id')->chunk(500, function (Collection $expenses) use ($handle): void {
                /** @var Collection<int, Expense> $expenses */
                foreach ($expenses as $expense) {
                    $row = $expense->only(self::COLUMNS);

                    // Plain dates, so a re-import reads them back unchanged.
                    $row['incurred_on'] = $expense->incurred_on->format('Y-m-d');

                    fputcsv($handle, array_map($this->sanitiseCell(...), $row));
                }
            });

            fclose($handle);
        };

        return response()->streamDownload(
            $callback,
            'expenses-'.now()->format('Y-m-d-His').'.csv',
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
