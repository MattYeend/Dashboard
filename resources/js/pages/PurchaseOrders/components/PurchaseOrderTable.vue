<script setup lang="ts">
import BulkActionButton from '@/components/table/BulkActionButton.vue';
import ResourceTable from '@/components/table/ResourceTable.vue';
import type { ResourceTableColumn } from '@/components/table/ResourceTable.vue';
import RowActions from '@/components/table/RowActions.vue';
import { formatDate } from '@/lib/formatters';
import {
    edit as purchaseOrdersEdit,
    show as purchaseOrdersShow,
} from '@/routes/purchase-orders';
import type { PurchaseOrder } from '@/types';
import PurchaseOrderStatusBadge from './PurchaseOrderStatusBadge.vue';

defineProps<{
    purchaseOrders: PurchaseOrder[];
}>();

const selected = defineModel<Array<number | string>>('selected', {
    required: true,
});

const emit = defineEmits<{
    delete: [id: number];
    bulkDelete: [ids: Array<number | string>];
}>();

const columns: ResourceTableColumn[] = [
    { key: 'po_number', label: 'Purchase order number' },
    { key: 'supplier', label: 'Supplier' },
    { key: 'title', label: 'Reference' },
    { key: 'buyer', label: 'Buyer' },
    { key: 'total_amount', label: 'Total' },
    { key: 'expected_at', label: 'Expected delivery' },
    { key: 'status', label: 'Status' },
];
</script>

<template>
    <ResourceTable
        v-model:selected="selected"
        :rows="purchaseOrders"
        :columns="columns"
        row-key="id"
        selectable
        empty-message="No purchase orders found."
    >
        <template #bulk-actions="{ selected: selection }">
            <BulkActionButton @click="emit('bulkDelete', selection)">
                Delete selected
            </BulkActionButton>
        </template>

        <template #cell-po_number="{ row }">
            <span class="font-medium text-gray-300">{{ row.po_number }}</span>
        </template>

        <template #cell-supplier="{ row }">
            {{ row.supplier?.name ?? '-' }}
        </template>

        <template #cell-buyer="{ row }">
            {{ row.buyer?.name ?? '-' }}
        </template>

        <template #cell-total_amount="{ row }">
            {{ row.total_amount ?? '-' }}
        </template>

        <template #cell-expected_at="{ row }">
            {{ row.expected_at ? formatDate(row.expected_at) : '-' }}
        </template>

        <template #cell-status="{ row }">
            <PurchaseOrderStatusBadge :status="row.status" />
        </template>

        <template #actions="{ row }">
            <span v-if="row.deleted_at">Deleted</span>
            <RowActions
                v-else
                :show-href="purchaseOrdersShow.url(row.id)"
                :edit-href="purchaseOrdersEdit.url(row.id)"
                @delete="emit('delete', row.id)"
            />
        </template>
    </ResourceTable>
</template>
