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
    create as purchaseOrdersCreate,
    destroy as purchaseOrdersDestroy,
    exportMethod as purchaseOrdersExport,
    index as purchaseOrdersIndex,
} from '@/routes/purchase-orders';
import purchaseOrdersBulk from '@/routes/purchase-orders/bulk';
import type {
    Pagination as PaginationMeta,
    PaginationLink,
    PermissionsMeta,
    PurchaseOrder,
} from '@/types';
import PurchaseOrderTable from './components/PurchaseOrderTable.vue';

interface Props {
    purchaseOrders: {
        data: PurchaseOrder[];
        links: PaginationLink[];
        meta: PaginationMeta;
    };
    statuses: { id: number; title: string }[];
    permissions_meta: PermissionsMeta;
    sort_fields: Record<string, string>;
    trash_filters: Record<string, string>;
}

const props = defineProps<Props>();

const {
    filters,
    filterFields: baseFilterFields,
    applyFilters,
} = useIndexFilters({
    url: () => purchaseOrdersIndex.url(),
    searchPlaceholder: 'Search purchase orders…',
    sortFields: () => props.sort_fields,
    trashFilters: () => props.trash_filters,
    defaultSortBy: 'created_at',
    defaultSortDirection: 'desc',
});

const statusField = computed(() => ({
    key: 'status_id',
    type: 'select' as const,
    label: 'Status',
    options: props.statuses.map((status) => ({
        value: String(status.id),
        label: status.title,
    })),
}));

const filterFields = computed(() => [
    ...baseFilterFields.value,
    statusField.value,
]);

const selectedIds = ref<Array<number | string>>([]);

const deleteAction = useRowAction((id, options) =>
    router.delete(purchaseOrdersDestroy.url(id), options),
);

const bulkDeleteAction = useBulkAction(
    (ids, options) =>
        router.post(purchaseOrdersBulk.delete.url(), { ids }, options),
    () => {
        selectedIds.value = [];
    },
);
</script>

<template>
    <Head title="Purchase orders" />

    <div class="py-6">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <IndexHeader
                title="Purchase orders"
                :create-href="purchaseOrdersCreate.url()"
                create-label="Create purchase order"
                :can-create="permissions_meta.can_create"
                :export-href="purchaseOrdersExport.url()"
                :can-export="permissions_meta.can_export"
            />

            <FilterBar
                v-model="filters"
                :fields="filterFields"
                @change="applyFilters"
            />

            <PurchaseOrderTable
                v-model:selected="selectedIds"
                :purchase-orders="purchaseOrders.data"
                @delete="deleteAction.request"
                @bulk-delete="bulkDeleteAction.request"
            />

            <Pagination
                :meta="purchaseOrders.meta"
                :links="purchaseOrders.links"
                resource-label="purchase orders"
            />
        </div>

        <ConfirmDialog
            v-model:open="deleteAction.open"
            title="Delete purchase order"
            description="This purchase order will be moved to trash."
            confirm-label="Delete"
            :processing="deleteAction.processing"
            @confirm="deleteAction.confirm"
        />

        <ConfirmDialog
            v-model:open="bulkDeleteAction.open"
            title="Delete purchase orders"
            :description="`${bulkDeleteAction.ids.length} purchase order(s) will be moved to trash.`"
            confirm-label="Delete"
            :processing="bulkDeleteAction.processing"
            @confirm="bulkDeleteAction.confirm"
        />
    </div>
</template>
