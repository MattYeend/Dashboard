<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import BulkActionButton from '@/components/table/BulkActionButton.vue';
import ResourceTable from '@/components/table/ResourceTable.vue';
import type { ResourceTableColumn } from '@/components/table/ResourceTable.vue';
import RowActions from '@/components/table/RowActions.vue';
import { formatDecimalMoney } from '@/lib/decimalMoney';
import { formatDate } from '@/lib/formatters';
import ExpenseStatusBadge from '@/pages/ExpenseStatuses/components/ExpenseStatusBadge.vue';
import { edit as expensesEdit, show as expensesShow } from '@/routes/expenses';
import type { Expense } from '@/types';

const props = defineProps<{
    expenses: Expense[];
    categories: Record<string, string>;
    canBulkDelete: boolean;
}>();

const selected = defineModel<Array<number | string>>('selected', {
    required: true,
});

const emit = defineEmits<{
    delete: [id: number];
    bulkDelete: [ids: Array<number | string>];
}>();

const columns: ResourceTableColumn[] = [
    { key: 'reference', label: 'Expense reference' },
    { key: 'claimant', label: 'Claimant' },
    { key: 'description', label: 'Description' },
    { key: 'category', label: 'Category' },
    { key: 'supplier', label: 'Supplier' },
    { key: 'incurred_on', label: 'Date incurred' },
    { key: 'total_amount', label: 'Total' },
    { key: 'status', label: 'Status' },
];

/** Only draft and rejected expenses may be edited or deleted. */
function isOpen(expense: Expense): boolean {
    return ['draft', 'rejected'].includes(expense.status?.system_key ?? '');
}

/** The server rejects the whole batch if any row is locked. */
function requestBulkDelete(ids: Array<number | string>): void {
    emit(
        'bulkDelete',
        props.expenses
            .filter((expense) => ids.includes(expense.id))
            .filter((expense) => !expense.deleted_at && isOpen(expense))
            .map((expense) => expense.id),
    );
}
</script>

<template>
    <ResourceTable
        v-model:selected="selected"
        :rows="expenses"
        :columns="columns"
        row-key="id"
        :selectable="canBulkDelete"
        empty-message="No expenses found."
    >
        <template #bulk-actions="{ selected: selection }">
            <BulkActionButton @click="requestBulkDelete(selection)">
                Delete selected
            </BulkActionButton>
        </template>

        <template #cell-reference="{ row }">
            <span class="font-medium text-gray-300">{{ row.reference }}</span>
        </template>

        <template #cell-claimant="{ row }">
            {{ row.claimant?.name ?? '-' }}
        </template>

        <template #cell-category="{ row }">
            {{ categories[row.category] ?? row.category }}
        </template>

        <template #cell-supplier="{ row }">
            {{ row.supplier?.name ?? '-' }}
        </template>

        <template #cell-incurred_on="{ row }">
            {{ formatDate(row.incurred_on) }}
        </template>

        <template #cell-total_amount="{ row }">
            {{ formatDecimalMoney(row.total_amount, row.currency ?? 'GBP') }}
        </template>

        <template #cell-status="{ row }">
            <ExpenseStatusBadge :status="row.status" />
        </template>

        <template #actions="{ row }">
            <span v-if="row.deleted_at">Deleted</span>
            <RowActions
                v-else-if="isOpen(row)"
                :show-href="expensesShow.url(row.id)"
                :edit-href="expensesEdit.url(row.id)"
                @delete="emit('delete', row.id)"
            />
            <Link v-else :href="expensesShow.url(row.id)">View</Link>
        </template>
    </ResourceTable>
</template>
