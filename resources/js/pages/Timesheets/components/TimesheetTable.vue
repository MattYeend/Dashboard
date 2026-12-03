<script setup lang="ts">
import { computed } from 'vue';
import BulkActionButton from '@/components/table/BulkActionButton.vue';
import ResourceTable from '@/components/table/ResourceTable.vue';
import type { ResourceTableColumn } from '@/components/table/ResourceTable.vue';
import RowActions from '@/components/table/RowActions.vue';
import { formatDate } from '@/lib/formatters';
import { formatMinutes } from '@/lib/timesheets';
import {
    edit as timesheetsEdit,
    show as timesheetsShow,
} from '@/routes/timesheets';
import type { Timesheet } from '@/types';
import TimesheetStatusPill from './TimesheetStatusPill.vue';

const props = defineProps<{
    timesheets: Timesheet[];
    showUser: boolean;
}>();

const selected = defineModel<Array<number | string>>('selected', {
    required: true,
});

const emit = defineEmits<{
    delete: [id: number];
    bulkDelete: [ids: Array<number | string>];
}>();

// Users without 'view any timesheet' only receive their own sheets, so the
// User column would be the same name on every row.
const columns = computed<ResourceTableColumn[]>(() => [
    ...(props.showUser ? [{ key: 'user', label: 'User' }] : []),
    { key: 'week_start', label: 'Week starting' },
    { key: 'total_minutes', label: 'Total time' },
    { key: 'status', label: 'Status' },
]);
</script>

<template>
    <ResourceTable
        v-model:selected="selected"
        :rows="timesheets"
        :columns="columns"
        row-key="id"
        selectable
        empty-message="No timesheets found."
    >
        <template #bulk-actions="{ selected: selection }">
            <BulkActionButton @click="emit('bulkDelete', selection)">
                Delete selected
            </BulkActionButton>
        </template>

        <template #cell-user="{ row }">
            <span class="font-medium text-gray-300">
                {{ row.user?.name ?? '-' }}
            </span>
        </template>

        <template #cell-week_start="{ row }">
            {{ formatDate(row.week_start) }}
        </template>

        <template #cell-total_minutes="{ row }">
            {{ formatMinutes(row.total_minutes) }}
        </template>

        <template #cell-status="{ row }">
            <TimesheetStatusPill :status="row.status" />
        </template>

        <template #actions="{ row }">
            <RowActions
                :show-href="timesheetsShow.url(row.id)"
                :edit-href="timesheetsEdit.url(row.id)"
                @delete="emit('delete', row.id)"
            />
        </template>
    </ResourceTable>
</template>
