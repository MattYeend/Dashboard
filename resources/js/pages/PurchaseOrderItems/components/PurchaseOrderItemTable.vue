<script setup lang="ts">
import BulkActionButton from '@/components/table/BulkActionButton.vue';
import ResourceTable from '@/components/table/ResourceTable.vue';
import type { ResourceTableColumn } from '@/components/table/ResourceTable.vue';
import RowActions from '@/components/table/RowActions.vue';
import {
    edit as purchaseOrderItemsEdit,
    show as purchaseOrderItemsShow,
} from '@/routes/purchase-orders/purchase-order-items';
import type { PurchaseOrderItem } from '@/types';

const props = defineProps<{
    purchaseOrderId: number;
    purchaseOrderItems: PurchaseOrderItem[];
}>();

const selected = defineModel<Array<number | string>>('selected', {
    required: true,
});

const emit = defineEmits<{
    delete: [id: number];
    bulkDelete: [ids: Array<number | string>];
}>();

const columns: ResourceTableColumn[] = [
    { key: 'position', label: 'Position' },
    { key: 'product', label: 'Product' },
    { key: 'name', label: 'Name' },
    { key: 'quantity', label: 'Quantity' },
    { key: 'unit_price', label: 'Unit cost' },
    { key: 'quantity_received', label: 'Received' },
    { key: 'line_total', label: 'Line total' },
];

function routeParams(id: number): {
    purchaseOrder: number;
    purchaseOrderItem: number;
} {
    return { purchaseOrder: props.purchaseOrderId, purchaseOrderItem: id };
}
</script>

<template>
    <ResourceTable
        v-model:selected="selected"
        :rows="purchaseOrderItems"
        :columns="columns"
        row-key="id"
        selectable
        empty-message="No purchase order items found."
    >
        <template #bulk-actions="{ selected: selection }">
            <BulkActionButton @click="emit('bulkDelete', selection)">
                Delete selected
            </BulkActionButton>
        </template>

        <template #cell-position="{ row }">
            {{ row.position ?? '-' }}
        </template>

        <template #cell-product="{ row }">
            {{ row.product?.name ?? '-' }}
        </template>

        <template #cell-name="{ row }">
            <span class="font-medium text-gray-300">{{ row.name }}</span>
        </template>

        <template #cell-quantity_received="{ row }">
            {{ row.quantity_received ?? '0' }}
        </template>

        <template #cell-line_total="{ row }">
            {{ row.line_total ?? '-' }}
        </template>

        <template #actions="{ row }">
            <span v-if="row.deleted_at">Deleted</span>
            <RowActions
                v-else
                :show-href="purchaseOrderItemsShow.url(routeParams(row.id))"
                :edit-href="purchaseOrderItemsEdit.url(routeParams(row.id))"
                @delete="emit('delete', row.id)"
            />
        </template>
    </ResourceTable>
</template>
