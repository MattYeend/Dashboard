<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import FilterBar from '@/components/table/FilterBar.vue';
import IndexHeader from '@/components/table/IndexHeader.vue';
import Pagination from '@/components/table/Pagination.vue';
import { useBulkAction, useRowAction } from '@/composables/useConfirmedAction';
import { useIndexFilters } from '@/composables/useIndexFilters';
import {
    create as timeEntriesCreate,
    destroy as timeEntriesDestroy,
    exportMethod as timeEntriesExport,
    index as timeEntriesIndex,
} from '@/routes/time-entries';
import timeEntriesBulk from '@/routes/time-entries/bulk';
import type {
    Pagination as PaginationMeta,
    PaginationLink,
    PermissionsMeta,
    TimeEntry,
    TimeEntryWorkItemType,
} from '@/types';
import TimeEntryTable from './components/TimeEntryTable.vue';

interface Props {
    timeEntries: {
        data: TimeEntry[];
        links: PaginationLink[];
        meta: PaginationMeta;
    };
    timeable_types: TimeEntryWorkItemType[];
    permissions_meta: PermissionsMeta & { can_view_all?: boolean };
    sort_fields: Record<string, string>;
    trash_filters: Record<string, string>;
}

const props = defineProps<Props>();

const { filters, filterFields, applyFilters } = useIndexFilters({
    url: () => timeEntriesIndex.url(),
    searchPlaceholder: 'Search time entries…',
    sortFields: () => props.sort_fields,
    trashFilters: () => props.trash_filters,
    extraFilters: [
        {
            key: 'timeable_type',
            type: 'select',
            options: () => [
                { value: '', label: 'All work item types' },
                ...props.timeable_types.map((type) => ({
                    value: type.key,
                    label: type.label,
                })),
            ],
        },
        {
            key: 'is_billable',
            type: 'select',
            options: () => [
                { value: '', label: 'Billable and non-billable' },
                { value: '1', label: 'Billable' },
                { value: '0', label: 'Non-billable' },
            ],
        },
    ],
    defaultSortBy: 'entry_date',
    defaultSortDirection: 'desc',
});

const selectedIds = ref<Array<number | string>>([]);

const deleteAction = useRowAction((id, options) =>
    router.delete(timeEntriesDestroy.url(id), options),
);

const bulkDeleteAction = useBulkAction(
    (ids, options) =>
        router.post(timeEntriesBulk.delete.url(), { ids }, options),
    () => {
        selectedIds.value = [];
    },
);
</script>

<template>
    <Head title="Time entries" />

    <div class="py-6">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <IndexHeader
                title="Time entries"
                :create-href="timeEntriesCreate.url()"
                create-label="Add Time Entry"
                :can-create="permissions_meta.can_create"
                :export-href="timeEntriesExport.url()"
                :can-export="permissions_meta.can_export"
            />

            <FilterBar
                v-model="filters"
                :fields="filterFields"
                @change="applyFilters"
            />

            <TimeEntryTable
                v-model:selected="selectedIds"
                :time-entries="timeEntries.data"
                :show-user="permissions_meta.can_view_all === true"
                @delete="deleteAction.request"
                @bulk-delete="bulkDeleteAction.request"
            />

            <Pagination
                :meta="timeEntries.meta"
                :links="timeEntries.links"
                resource-label="time entries"
            />
        </div>

        <ConfirmDialog
            v-model:open="deleteAction.open"
            title="Delete time entry"
            description="This time entry will be moved to trash."
            confirm-label="Delete"
            :processing="deleteAction.processing"
            @confirm="deleteAction.confirm"
        />

        <ConfirmDialog
            v-model:open="bulkDeleteAction.open"
            title="Delete time entries"
            :description="`${bulkDeleteAction.ids.length} time entry record(s) will be moved to trash.`"
            confirm-label="Delete"
            :processing="bulkDeleteAction.processing"
            @confirm="bulkDeleteAction.confirm"
        />
    </div>
</template>
