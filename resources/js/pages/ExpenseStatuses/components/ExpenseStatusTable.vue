<script setup lang="ts">
import BulkActionButton from '@/components/table/BulkActionButton.vue';
import ResourceTable from '@/components/table/ResourceTable.vue';
import type { ResourceTableColumn } from '@/components/table/ResourceTable.vue';
import RowActions from '@/components/table/RowActions.vue';
import {
    edit as expenseStatusesEdit,
    show as expenseStatusesShow,
} from '@/routes/expense-statuses';
import type { ExpenseStatus } from '@/types';
import ExpenseStatusBadge from './ExpenseStatusBadge.vue';

defineProps<{
    expenseStatuses: ExpenseStatus[];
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
    { key: 'system_key', label: 'System key' },
    { key: 'background_colour', label: 'Border colour' },
    { key: 'text_colour', label: 'Text colour' },
];
</script>

<template>
    <ResourceTable
        v-model:selected="selected"
        :rows="expenseStatuses"
        :columns="columns"
        row-key="id"
        selectable
        empty-message="No expense statuses found."
    >
        <template #bulk-actions="{ selected: selection }">
            <BulkActionButton @click="emit('bulkDelete', selection)">
                Delete selected
            </BulkActionButton>
        </template>

        <template #cell-title="{ row }">
            <ExpenseStatusBadge :status="row" />
        </template>

        <template #cell-system_key="{ row }">
            {{ row.system_key ?? '-' }}
        </template>

        <template #actions="{ row }">
            <span v-if="row.deleted_at">Deleted</span>
            <RowActions
                v-else
                :show-href="expenseStatusesShow.url(row.id)"
                :edit-href="expenseStatusesEdit.url(row.id)"
                @delete="emit('delete', row.id)"
            />
        </template>
    </ResourceTable>
</template>
