<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import FilterBar from '@/components/table/FilterBar.vue';
import IndexHeader from '@/components/table/IndexHeader.vue';
import Pagination from '@/components/table/Pagination.vue';
import { useBulkAction, useRowAction } from '@/composables/useConfirmedAction';
import { useIndexFilters } from '@/composables/useIndexFilters';
import {
    create as projectsCreate,
    destroy as projectsDestroy,
    exportMethod as projectsExport,
    index as projectsIndex,
} from '@/routes/projects';
import projectsBulk from '@/routes/projects/bulk';
import type {
    Pagination as PaginationMeta,
    PaginationLink,
    PermissionsMeta,
    Project,
} from '@/types';
import ProjectTable from './components/ProjectTable.vue';

interface Props {
    projects: {
        data: Project[];
        links: PaginationLink[];
        meta: PaginationMeta;
    };
    statuses: { id: number; title: string }[];
    permissions_meta: PermissionsMeta;
    sort_fields: Record<string, string>;
    trash_filters: Record<string, string>;
}

const props = defineProps<Props>();

const {
    filters,
    filterFields: baseFilterFields,
    applyFilters,
} = useIndexFilters({
    url: () => projectsIndex.url(),
    searchPlaceholder: 'Search projects…',
    sortFields: () => props.sort_fields,
    trashFilters: () => props.trash_filters,
    defaultSortBy: 'created_at',
    defaultSortDirection: 'desc',
});

const statusField = computed(() => ({
    key: 'status_id',
    type: 'select' as const,
    label: 'Status',
    options: props.statuses.map((status) => ({
        value: String(status.id),
        label: status.title,
    })),
}));

const filterFields = computed(() => [
    ...baseFilterFields.value,
    statusField.value,
]);

const selectedIds = ref<Array<number | string>>([]);

const deleteAction = useRowAction((id, options) =>
    router.delete(projectsDestroy.url(id), options),
);

const bulkDeleteAction = useBulkAction(
    (ids, options) => router.post(projectsBulk.delete.url(), { ids }, options),
    () => {
        selectedIds.value = [];
    },
);
</script>

<template>
    <Head title="Projects" />

    <div class="py-6">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <IndexHeader
                title="Projects"
                :create-href="projectsCreate.url()"
                create-label="Add Project"
                :can-create="permissions_meta.can_create"
                :export-href="projectsExport.url()"
                :can-export="permissions_meta.can_export"
            />

            <FilterBar
                v-model="filters"
                :fields="filterFields"
                @change="applyFilters"
            />

            <ProjectTable
                v-model:selected="selectedIds"
                :projects="projects.data"
                @delete="deleteAction.request"
                @bulk-delete="bulkDeleteAction.request"
            />

            <Pagination
                :meta="projects.meta"
                :links="projects.links"
                resource-label="projects"
            />
        </div>

        <ConfirmDialog
            v-model:open="deleteAction.open"
            title="Delete project"
            description="This project will be moved to trash."
            confirm-label="Delete"
            :processing="deleteAction.processing"
            @confirm="deleteAction.confirm"
        />

        <ConfirmDialog
            v-model:open="bulkDeleteAction.open"
            title="Delete projects"
            :description="`${bulkDeleteAction.ids.length} project(s) will be moved to trash.`"
            confirm-label="Delete"
            :processing="bulkDeleteAction.processing"
            @confirm="bulkDeleteAction.confirm"
        />
    </div>
</template>
