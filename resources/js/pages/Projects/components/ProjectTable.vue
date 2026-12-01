<script setup lang="ts">
import BulkActionButton from '@/components/table/BulkActionButton.vue';
import ResourceTable from '@/components/table/ResourceTable.vue';
import type { ResourceTableColumn } from '@/components/table/ResourceTable.vue';
import RowActions from '@/components/table/RowActions.vue';
import { formatDate } from '@/lib/formatters';
import ProjectStatusBadge from '@/pages/Projects/components/ProjectStatusBadge.vue';
import { edit as projectsEdit, show as projectsShow } from '@/routes/projects';
import type { Project } from '@/types';

defineProps<{
    projects: Project[];
}>();

const selected = defineModel<Array<number | string>>('selected', {
    required: true,
});

const emit = defineEmits<{
    delete: [id: number];
    bulkDelete: [ids: Array<number | string>];
}>();

const columns: ResourceTableColumn[] = [
    { key: 'code', label: 'Project Code' },
    { key: 'name', label: 'Name' },
    { key: 'owner', label: 'Owner' },
    { key: 'company', label: 'Client' },
    { key: 'due_date', label: 'Due Date' },
    { key: 'status', label: 'Status' },
];
</script>

<template>
    <ResourceTable
        v-model:selected="selected"
        :rows="projects"
        :columns="columns"
        row-key="id"
        selectable
        empty-message="No projects found."
    >
        <template #bulk-actions="{ selected: selection }">
            <BulkActionButton @click="emit('bulkDelete', selection)">
                Delete selected
            </BulkActionButton>
        </template>

        <template #cell-name="{ row }">
            <span class="font-medium text-gray-300">{{ row.name }}</span>
        </template>

        <template #cell-owner="{ row }">
            {{ row.owner?.name ?? '-' }}
        </template>

        <template #cell-company="{ row }">
            {{ row.company?.name ?? '-' }}
        </template>

        <template #cell-due_date="{ row }">
            {{ formatDate(row.due_date) }}
        </template>

        <template #cell-status="{ row }">
            <ProjectStatusBadge :status="row.status" />
        </template>

        <template #actions="{ row }">
            <RowActions
                :show-href="projectsShow.url(row.id)"
                :edit-href="projectsEdit.url(row.id)"
                @delete="emit('delete', row.id)"
            />
        </template>
    </ResourceTable>
</template>
