<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import FilterBar from '@/components/table/FilterBar.vue';
import IndexHeader from '@/components/table/IndexHeader.vue';
import Pagination from '@/components/table/Pagination.vue';
import { useBulkAction, useRowAction } from '@/composables/useConfirmedAction';
import { useIndexFilters } from '@/composables/useIndexFilters';
import { show as projectsShow } from '@/routes/projects';
import {
    create as milestonesCreate,
    destroy as milestonesDestroy,
    exportMethod as milestonesExport,
    index as milestonesIndex,
} from '@/routes/projects/milestones';
import milestonesBulk from '@/routes/projects/milestones/bulk';
import type {
    Milestone,
    Pagination as PaginationMeta,
    PaginationLink,
    PermissionsMeta,
    Project,
} from '@/types';
import MilestoneTable from './components/MilestoneTable.vue';

interface Props {
    project: Project;
    milestones: {
        data: Milestone[];
        links: PaginationLink[];
        meta: PaginationMeta;
    };
    permissions_meta: PermissionsMeta;
    sort_fields: Record<string, string>;
    trash_filters: Record<string, string>;
}

const props = defineProps<Props>();

const { filters, filterFields, applyFilters } = useIndexFilters({
    url: () => milestonesIndex.url({ project: props.project.id }),
    searchPlaceholder: 'Search milestones…',
    sortFields: () => props.sort_fields,
    trashFilters: () => props.trash_filters,
    defaultSortBy: 'position',
});

const selectedIds = ref<Array<number | string>>([]);

const deleteAction = useRowAction((id, options) =>
    router.delete(
        milestonesDestroy.url({
            project: props.project.id,
            milestone: id,
        }),
        options,
    ),
);

const bulkDeleteAction = useBulkAction(
    (ids, options) =>
        router.post(
            milestonesBulk.delete.url({ project: props.project.id }),
            { ids },
            options,
        ),
    () => {
        selectedIds.value = [];
    },
);
</script>

<template>
    <Head :title="`Milestones - ${project.code}`" />

    <div class="py-6">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="mb-2">
                <Link
                    :href="projectsShow.url(project.id)"
                    class="text-sm text-gray-400 hover:text-gray-300"
                >
                    &larr; Back to {{ project.code }}
                </Link>
            </div>

            <IndexHeader
                :title="`Milestones - ${project.code}`"
                :create-href="milestonesCreate.url({ project: project.id })"
                create-label="Add Milestone"
                :can-create="permissions_meta.can_create"
                :export-href="milestonesExport.url({ project: project.id })"
                :can-export="permissions_meta.can_export"
            />

            <FilterBar
                v-model="filters"
                :fields="filterFields"
                @change="applyFilters"
            />

            <MilestoneTable
                v-model:selected="selectedIds"
                :milestones="milestones.data"
                :project-id="project.id"
                @delete="deleteAction.request"
                @bulk-delete="bulkDeleteAction.request"
            />

            <Pagination
                :meta="milestones.meta"
                :links="milestones.links"
                resource-label="milestones"
            />
        </div>

        <ConfirmDialog
            v-model:open="deleteAction.open"
            title="Delete milestone"
            description="This milestone will be moved to trash."
            confirm-label="Delete"
            :processing="deleteAction.processing"
            @confirm="deleteAction.confirm"
        />

        <ConfirmDialog
            v-model:open="bulkDeleteAction.open"
            title="Delete milestones"
            :description="`${bulkDeleteAction.ids.length} milestone(s) will be moved to trash.`"
            confirm-label="Delete"
            :processing="bulkDeleteAction.processing"
            @confirm="bulkDeleteAction.confirm"
        />
    </div>
</template>
