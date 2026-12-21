<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import FilterBar from '@/components/table/FilterBar.vue';
import IndexHeader from '@/components/table/IndexHeader.vue';
import Pagination from '@/components/table/Pagination.vue';
import { Button } from '@/components/ui/button';
import { useBulkAction, useRowAction } from '@/composables/useConfirmedAction';
import { useIndexFilters } from '@/composables/useIndexFilters';
import { show as purchaseOrdersShow } from '@/routes/purchase-orders';
import {
    create as purchaseOrderItemsCreate,
    destroy as purchaseOrderItemsDestroy,
    exportMethod as purchaseOrderItemsExport,
    index as purchaseOrderItemsIndex,
} from '@/routes/purchase-orders/purchase-order-items';
import purchaseOrderItemsBulk from '@/routes/purchase-orders/purchase-order-items/bulk';
import type {
    Pagination as PaginationMeta,
    PaginationLink,
    PermissionsMeta,
    PurchaseOrderItem,
} from '@/types';
import PurchaseOrderItemTable from './components/PurchaseOrderItemTable.vue';

interface Props {
    purchaseOrder: { id: number; po_number: string };
    purchaseOrderItems: {
        data: PurchaseOrderItem[];
        links: PaginationLink[];
        meta: PaginationMeta;
    };
    permissions_meta: PermissionsMeta;
    sort_fields: Record<string, string>;
    trash_filters: Record<string, string>;
}

const props = defineProps<Props>();

const routeParams = { purchaseOrder: props.purchaseOrder.id };

const {
    filters,
    filterFields,
    applyFilters,
} = useIndexFilters({
    url: () => purchaseOrderItemsIndex.url(routeParams),
    searchPlaceholder: 'Search purchase order items…',
    sortFields: () => props.sort_fields,
    trashFilters: () => props.trash_filters,
    defaultSortBy: 'position',
    defaultSortDirection: 'asc',
});

const selectedIds = ref<Array<number | string>>([]);

const deleteAction = useRowAction((id, options) =>
    router.delete(
        purchaseOrderItemsDestroy.url({
            purchaseOrder: props.purchaseOrder.id,
            purchaseOrderItem: id,
        }),
        options,
    ),
);

const bulkDeleteAction = useBulkAction(
    (ids, options) =>
        router.post(
            purchaseOrderItemsBulk.delete.url(routeParams),
            { ids },
            options,
        ),
    () => {
        selectedIds.value = [];
    },
);
</script>

<template>
    <Head :title="`Purchase order items: ${purchaseOrder.po_number}`" />

    <div class="py-6">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="mb-4">
                <Button as-child variant="outline">
                    <Link :href="purchaseOrdersShow.url(purchaseOrder.id)">
                        Back to {{ purchaseOrder.po_number }}
                    </Link>
                </Button>
            </div>

            <IndexHeader
                :title="`Purchase order items: ${purchaseOrder.po_number}`"
                :create-href="purchaseOrderItemsCreate.url(routeParams)"
                create-label="Add purchase order item"
                :can-create="permissions_meta.can_create"
                :export-href="purchaseOrderItemsExport.url(routeParams)"
                :can-export="permissions_meta.can_export"
            />

            <FilterBar
                v-model="filters"
                :fields="filterFields"
                @change="applyFilters"
            />

            <PurchaseOrderItemTable
                v-model:selected="selectedIds"
                :purchase-order-id="purchaseOrder.id"
                :purchase-order-items="purchaseOrderItems.data"
                @delete="deleteAction.request"
                @bulk-delete="bulkDeleteAction.request"
            />

            <Pagination
                :meta="purchaseOrderItems.meta"
                :links="purchaseOrderItems.links"
                resource-label="purchase order items"
            />
        </div>

        <ConfirmDialog
            v-model:open="deleteAction.open"
            title="Delete purchase order item"
            description="This purchase order item will be moved to trash."
            confirm-label="Delete"
            :processing="deleteAction.processing"
            @confirm="deleteAction.confirm"
        />

        <ConfirmDialog
            v-model:open="bulkDeleteAction.open"
            title="Delete purchase order items"
            :description="`${bulkDeleteAction.ids.length} purchase order item(s) will be moved to trash.`"
            confirm-label="Delete"
            :processing="bulkDeleteAction.processing"
            @confirm="bulkDeleteAction.confirm"
        />
    </div>
</template>