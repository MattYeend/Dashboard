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
    create as timesheetsCreate,
    destroy as timesheetsDestroy,
    exportMethod as timesheetsExport,
    index as timesheetsIndex,
} from '@/routes/timesheets';
import timesheetsBulk from '@/routes/timesheets/bulk';
import type {
    Pagination as PaginationMeta,
    PaginationLink,
    PermissionsMeta,
    Timesheet,
} from '@/types';
import TimesheetTable from './components/TimesheetTable.vue';

interface Props {
    timesheets: {
        data: Timesheet[];
        links: PaginationLink[];
        meta: PaginationMeta;
    };
    statuses: { id: number; title: string }[];
    permissions_meta: PermissionsMeta & { can_view_all?: boolean };
    sort_fields: Record<string, string>;
    trash_filters: Record<string, string>;
}

const props = defineProps<Props>();

const { filters, filterFields, applyFilters } = useIndexFilters({
    url: () => timesheetsIndex.url(),
    searchPlaceholder: 'Search timesheets…',
    sortFields: () => props.sort_fields,
    trashFilters: () => props.trash_filters,
    extraFilters: [
        {
            key: 'status_id',
            type: 'select',
            options: () => [
                { value: '', label: 'All statuses' },
                ...props.statuses.map((status) => ({
                    value: String(status.id),
                    label: status.title,
                })),
            ],
        },
    ],
    defaultSortBy: 'week_start',
    defaultSortDirection: 'desc',
});

const selectedIds = ref<Array<number | string>>([]);

const deleteAction = useRowAction((id, options) =>
    router.delete(timesheetsDestroy.url(id), options),
);

const bulkDeleteAction = useBulkAction(
    (ids, options) =>
        router.post(timesheetsBulk.delete.url(), { ids }, options),
    () => {
        selectedIds.value = [];
    },
);
</script>

<template>
    <Head title="Timesheets" />

    <div class="py-6">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <IndexHeader
                title="Timesheets"
                :create-href="timesheetsCreate.url()"
                create-label="Add Timesheet"
                :can-create="permissions_meta.can_create"
                :export-href="timesheetsExport.url()"
                :can-export="permissions_meta.can_export"
            />

            <FilterBar
                v-model="filters"
                :fields="filterFields"
                @change="applyFilters"
            />

            <TimesheetTable
                v-model:selected="selectedIds"
                :timesheets="timesheets.data"
                :show-user="permissions_meta.can_view_all === true"
                @delete="deleteAction.request"
                @bulk-delete="bulkDeleteAction.request"
            />

            <Pagination
                :meta="timesheets.meta"
                :links="timesheets.links"
                resource-label="timesheets"
            />
        </div>

        <ConfirmDialog
            v-model:open="deleteAction.open"
            title="Delete timesheet"
            description="This timesheet will be moved to trash."
            confirm-label="Delete"
            :processing="deleteAction.processing"
            @confirm="deleteAction.confirm"
        />

        <ConfirmDialog
            v-model:open="bulkDeleteAction.open"
            title="Delete timesheets"
            :description="`${bulkDeleteAction.ids.length} timesheet(s) will be moved to trash.`"
            confirm-label="Delete"
            :processing="bulkDeleteAction.processing"
            @confirm="bulkDeleteAction.confirm"
        />
    </div>
</template>
