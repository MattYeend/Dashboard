<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import FilterBar from '@/components/table/FilterBar.vue';
import IndexHeader from '@/components/table/IndexHeader.vue';
import Pagination from '@/components/table/Pagination.vue';
import { useBulkAction, useRowAction } from '@/composables/useConfirmedAction';
import { useIndexFilters } from '@/composables/useIndexFilters';
import {
    create as expensesCreate,
    destroy as expensesDestroy,
    exportMethod as expensesExport,
    index as expensesIndex,
} from '@/routes/expenses';
import expensesBulk from '@/routes/expenses/bulk';
import type {
    Expense,
    ExpensePermissionsMeta,
    Pagination as PaginationMeta,
    PaginationLink,
} from '@/types';
import type { ExpenseFormOptions } from '@/types/forms';
import ExpenseApprovalFilter from './components/ExpenseApprovalFilter.vue';
import ExpenseTable from './components/ExpenseTable.vue';

interface Props {
    expenses: {
        data: Expense[];
        links: PaginationLink[];
        meta: PaginationMeta;
    };
    statuses: { id: number; title: string }[];
    categories: ExpenseFormOptions['categories'];
    supplierOptions: ExpenseFormOptions['supplierOptions'];
    purchaseOrderOptions: ExpenseFormOptions['purchaseOrderOptions'];
    permissions_meta: ExpensePermissionsMeta;
    sort_fields: Record<string, string>;
    trash_filters: Record<string, string>;
}

const props = defineProps<Props>();

const { filters, filterFields, applyFilters } = useIndexFilters({
    url: () => expensesIndex.url(),
    searchPlaceholder: 'Search expenses…',
    sortFields: () => props.sort_fields,
    trashFilters: () => props.trash_filters,
    extraFilters: [
        {
            key: 'status_id',
            type: 'select',
            options: () => [
                { value: '', label: 'All statuses' },
                ...props.statuses.map((status) => ({
                    value: String(status.id),
                    label: status.title,
                })),
            ],
        },
        {
            key: 'category',
            type: 'select',
            options: () => [
                { value: '', label: 'All categories' },
                ...Object.entries(props.categories).map(([value, label]) => ({
                    value,
                    label,
                })),
            ],
        },
        {
            key: 'supplier_id',
            type: 'select',
            options: () => [
                { value: '', label: 'All suppliers' },
                ...props.supplierOptions.map((supplier) => ({
                    value: String(supplier.id),
                    label: supplier.name,
                })),
            ],
        },
        {
            key: 'purchase_order_id',
            type: 'select',
            options: () => [
                { value: '', label: 'All purchase orders' },
                ...props.purchaseOrderOptions.map((order) => ({
                    value: String(order.id),
                    label: order.po_number,
                })),
            ],
        },
    ],
    defaultSortBy: 'created_at',
    defaultSortDirection: 'desc',
});

const isAwaitingApproval = computed(
    () =>
        filters.value.status_id ===
        String(props.permissions_meta.submitted_status_id),
);

function toggleAwaitingApproval(): void {
    filters.value = {
        ...filters.value,
        status_id: isAwaitingApproval.value
            ? ''
            : String(props.permissions_meta.submitted_status_id),
    };

    applyFilters();
}

const exportHref = computed(() =>
    expensesExport.url({
        query: Object.fromEntries(
            Object.entries(filters.value).filter(([, value]) => value !== ''),
        ),
    }),
);

const selectedIds = ref<Array<number | string>>([]);

const deleteAction = useRowAction((id, options) =>
    router.delete(expensesDestroy.url(id), options),
);

const bulkDeleteAction = useBulkAction(
    (ids, options) => router.post(expensesBulk.delete.url(), { ids }, options),
    () => {
        selectedIds.value = [];
    },
);
</script>

<template>
    <Head title="Expenses" />

    <div class="py-6">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <IndexHeader
                title="Expenses"
                :create-href="expensesCreate.url()"
                create-label="Create expense"
                :can-create="permissions_meta.can_create"
                :export-href="exportHref"
                :can-export="permissions_meta.can_export"
            />

            <ExpenseApprovalFilter
                v-if="
                    permissions_meta.can_approve &&
                    permissions_meta.submitted_status_id
                "
                :active="isAwaitingApproval"
                @toggle="toggleAwaitingApproval"
            />

            <FilterBar
                v-model="filters"
                :fields="filterFields"
                @change="applyFilters"
            />

            <ExpenseTable
                v-model:selected="selectedIds"
                :expenses="expenses.data"
                :categories="categories"
                :can-bulk-delete="permissions_meta.can_bulk_delete"
                @delete="deleteAction.request"
                @bulk-delete="bulkDeleteAction.request"
            />

            <Pagination
                :meta="expenses.meta"
                :links="expenses.links"
                resource-label="expenses"
            />
        </div>

        <ConfirmDialog
            v-model:open="deleteAction.open"
            title="Delete expense"
            description="This expense will be moved to trash."
            confirm-label="Delete"
            :processing="deleteAction.processing"
            @confirm="deleteAction.confirm"
        />

        <ConfirmDialog
            v-model:open="bulkDeleteAction.open"
            title="Delete expenses"
            :description="`${bulkDeleteAction.ids.length} draft or rejected expense(s) will be moved to trash.`"
            confirm-label="Delete"
            :processing="bulkDeleteAction.processing"
            @confirm="bulkDeleteAction.confirm"
        />
    </div>
</template>
