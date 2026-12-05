<script setup lang="ts">
import { computed } from 'vue';
import BulkActionButton from '@/components/table/BulkActionButton.vue';
import ResourceTable from '@/components/table/ResourceTable.vue';
import type { ResourceTableColumn } from '@/components/table/ResourceTable.vue';
import RowActions from '@/components/table/RowActions.vue';
import { formatDate } from '@/lib/formatters';
import { workItemLabel } from '@/lib/timeEntries';
import { formatMinutes } from '@/lib/timesheets';
import {
    edit as timeEntriesEdit,
    show as timeEntriesShow,
} from '@/routes/time-entries';
import type { TimeEntry } from '@/types';

const props = defineProps<{
    timeEntries: TimeEntry[];
    showUser: boolean;
}>();

const selected = defineModel<Array<number | string>>('selected', {
    required: true,
});

const emit = defineEmits<{
    delete: [id: number];
    bulkDelete: [ids: Array<number | string>];
}>();

// Users without 'view any time entry' only receive their own entries, so the
// User column would be the same name on every row.
const columns = computed<ResourceTableColumn[]>(() => [
    ...(props.showUser ? [{ key: 'user', label: 'User' }] : []),
    { key: 'entry_date', label: 'Date' },
    { key: 'timeable', label: 'Work item' },
    { key: 'duration_minutes', label: 'Duration' },
    { key: 'is_billable', label: 'Billable' },
]);
</script>

<template>
    <ResourceTable
        v-model:selected="selected"
        :rows="timeEntries"
        :columns="columns"
        row-key="id"
        selectable
        empty-message="No time entries found."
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

        <template #cell-entry_date="{ row }">
            {{ formatDate(row.entry_date) }}
        </template>

        <template #cell-timeable="{ row }">
            {{ workItemLabel(row) }}
        </template>

        <template #cell-duration_minutes="{ row }">
            {{ formatMinutes(row.duration_minutes) }}
        </template>

        <template #cell-is_billable="{ row }">
            {{ row.is_billable ? 'Yes' : 'No' }}
        </template>

        <template #actions="{ row }">
            <span v-if="row.deleted_at">Deleted</span>
            <RowActions
                v-else
                :show-href="timeEntriesShow.url(row.id)"
                :edit-href="timeEntriesEdit.url(row.id)"
                @delete="emit('delete', row.id)"
            />
        </template>
    </ResourceTable>
</template>
