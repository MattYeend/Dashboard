<script setup lang="ts">
import BulkActionButton from '@/components/table/BulkActionButton.vue';
import ResourceTable from '@/components/table/ResourceTable.vue';
import type { ResourceTableColumn } from '@/components/table/ResourceTable.vue';
import RowActions from '@/components/table/RowActions.vue';
import { formatDate } from '@/lib/formatters';
import {
    edit as milestonesEdit,
    show as milestonesShow,
} from '@/routes/projects/milestones';
import type { Milestone } from '@/types';

defineProps<{
    milestones: Milestone[];
    projectId: number;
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
    { key: 'due_date', label: 'Due Date' },
    { key: 'completed_at', label: 'Completed' },
    { key: 'position', label: 'Position' },
];
</script>

<template>
    <ResourceTable
        v-model:selected="selected"
        :rows="milestones"
        :columns="columns"
        row-key="id"
        selectable
        empty-message="No milestones found."
    >
        <template #bulk-actions="{ selected: selection }">
            <BulkActionButton @click="emit('bulkDelete', selection)">
                Delete selected
            </BulkActionButton>
        </template>

        <template #cell-title="{ row }">
            <span class="font-medium text-gray-300">{{ row.title }}</span>
        </template>

        <template #cell-due_date="{ row }">
            {{ formatDate(row.due_date) }}
        </template>

        <template #cell-completed_at="{ row }">
            {{ formatDate(row.completed_at) }}
        </template>

        <template #cell-position="{ row }">
            {{ row.position ?? '-' }}
        </template>

        <template #actions="{ row }">
            <RowActions
                :show-href="
                    milestonesShow.url({
                        project: projectId,
                        milestone: row.id,
                    })
                "
                :edit-href="
                    milestonesEdit.url({
                        project: projectId,
                        milestone: row.id,
                    })
                "
                @delete="emit('delete', row.id)"
            />
        </template>
    </ResourceTable>
</template>
