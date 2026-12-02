<script setup lang="ts">
import BulkActionButton from '@/components/table/BulkActionButton.vue';
import ResourceTable from '@/components/table/ResourceTable.vue';
import type { ResourceTableColumn } from '@/components/table/ResourceTable.vue';
import RowActions from '@/components/table/RowActions.vue';
import {
    edit as timesheetStatusesEdit,
    show as timesheetStatusesShow,
} from '@/routes/timesheet-statuses';
import type { TimesheetStatus } from '@/types';
import TimesheetStatusBadge from './TimesheetStatusBadge.vue';

defineProps<{
    timesheetStatuses: TimesheetStatus[];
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
    { key: 'preview', label: 'Preview' },
];
</script>

<template>
    <ResourceTable
        v-model:selected="selected"
        :rows="timesheetStatuses"
        :columns="columns"
        row-key="id"
        selectable
        empty-message="No timesheet statuses found."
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

        <template #cell-preview="{ row }">
            <TimesheetStatusBadge
                :title="row.title"
                :background-colour="row.background_colour"
                :text-colour="row.text_colour"
            />
        </template>

        <template #actions="{ row }">
            <RowActions
                :show-href="timesheetStatusesShow.url(row.id)"
                :edit-href="timesheetStatusesEdit.url(row.id)"
                @delete="emit('delete', row.id)"
            />
        </template>
    </ResourceTable>
</template>
