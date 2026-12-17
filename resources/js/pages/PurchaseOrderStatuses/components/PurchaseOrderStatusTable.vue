<script setup lang="ts">
import BulkActionButton from '@/components/table/BulkActionButton.vue';
import ResourceTable from '@/components/table/ResourceTable.vue';
import type { ResourceTableColumn } from '@/components/table/ResourceTable.vue';
import RowActions from '@/components/table/RowActions.vue';
import {
    edit as purchaseOrderStatusesEdit,
    show as purchaseOrderStatusesShow,
} from '@/routes/purchase-order-statuses';
import type { PurchaseOrderStatus } from '@/types';

defineProps<{
    purchaseOrderStatuses: PurchaseOrderStatus[];
}>();

const selected = defineModel<Array<number | string>>('selected', {
    required: true,
});

const emit = defineEmits<{
    delete: [id: number];
    bulkDelete: [ids: Array<number | string>];
}>();

const columns: ResourceTableColumn[] = [
    { key: 'title', label: 'Title' },
    { key: 'description', label: 'Description' },
    { key: 'background_colour', label: 'Background colour' },
    { key: 'text_colour', label: 'Text colour' },
];
</script>

<template>
    <ResourceTable
        v-model:selected="selected"
        :rows="purchaseOrderStatuses"
        :columns="columns"
        row-key="id"
        selectable
        empty-message="No purchase order statuses found."
    >
        <template #bulk-actions="{ selected: selection }">
            <BulkActionButton @click="emit('bulkDelete', selection)">
                Delete selected
            </BulkActionButton>
        </template>

        <template #cell-title="{ row }">
            <span class="font-medium text-gray-300">{{ row.title }}</span>
        </template>

        <template #cell-description="{ row }">
            {{ row.description ?? '-' }}
        </template>

        <template #actions="{ row }">
            <span v-if="row.deleted_at">Deleted</span>
            <RowActions
                v-else
                :show-href="purchaseOrderStatusesShow.url(row.id)"
                :edit-href="purchaseOrderStatusesEdit.url(row.id)"
                @delete="emit('delete', row.id)"
            />
        </template>
    </ResourceTable>
</template>
