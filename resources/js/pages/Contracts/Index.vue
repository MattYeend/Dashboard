<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import FilterBar from '@/components/table/FilterBar.vue';
import IndexHeader from '@/components/table/IndexHeader.vue';
import Pagination from '@/components/table/Pagination.vue';
import { useBulkAction, useRowAction } from '@/composables/useConfirmedAction';
import { useIndexFilters } from '@/composables/useIndexFilters';
import ContractTable from '@/pages/Contracts/components/ContractTable.vue';
import {
    create as contractsCreate,
    destroy as contractsDestroy,
    exportMethod as contractsExport,
    forceDelete as contractsForceDelete,
    index as contractsIndex,
    restore as contractsRestore,
} from '@/routes/contracts';
import contractsBulk from '@/routes/contracts/bulk';
import type {
    Contract,
    ContractPermissionsMeta,
    Pagination as PaginationMeta,
    PaginationLink,
} from '@/types';
import type { SelectOption } from '@/types/forms';

const props = defineProps<{
    contracts: {
        data: Contract[];
        links: PaginationLink[];
        meta: PaginationMeta;
    };
    statuses: { id: number; title: string }[];
    contractableTypes: SelectOption[];
    ownerOptions: SelectOption[];
    permissions_meta: ContractPermissionsMeta;
    sort_fields: Record<string, string>;
    trash_filters: Record<string, string>;
}>();

function filterOptions(allLabel: string, options: SelectOption[]) {
    return [
        { value: '', label: allLabel },
        ...options.map((option) => ({
            value: String(option.value),
            label: option.label,
        })),
    ];
}

const { filters, filterFields, applyFilters } = useIndexFilters({
    url: () => contractsIndex.url(),
    searchPlaceholder: 'Search contracts…',
    sortFields: () => props.sort_fields,
    trashFilters: () => props.trash_filters,
    extraFilters: [
        {
            key: 'status_id',
            type: 'select',
            options: () =>
                filterOptions(
                    'All statuses',
                    props.statuses.map((status) => ({
                        value: status.id,
                        label: status.title,
                    })),
                ),
        },
        {
            key: 'contractable_type',
            type: 'select',
            options: () =>
                filterOptions('All party types', props.contractableTypes),
        },
        {
            key: 'owner_id',
            type: 'select',
            options: () => filterOptions('All owners', props.ownerOptions),
        },
    ],
    defaultSortBy: 'created_at',
    defaultSortDirection: 'desc',
});

/** The export honours the filters currently on screen. */
const exportHref = computed(() =>
    contractsExport.url({
        query: Object.fromEntries(
            Object.entries(filters.value).filter(([, value]) => value !== ''),
        ),
    }),
);

const selectedIds = ref<Array<number | string>>([]);

function clearSelection(): void {
    selectedIds.value = [];
}

const deleteAction = useRowAction((id, options) =>
    router.delete(contractsDestroy.url(id), options),
);

const restoreAction = useRowAction((id, options) =>
    router.post(contractsRestore.url(id), {}, options),
);

const forceDeleteAction = useRowAction((id, options) =>
    router.delete(contractsForceDelete.url(id), options),
);

const bulkDeleteAction = useBulkAction(
    (ids, options) => router.post(contractsBulk.delete.url(), { ids }, options),
    clearSelection,
);

const bulkRestoreAction = useBulkAction(
    (ids, options) =>
        router.post(contractsBulk.restore.url(), { ids }, options),
    clearSelection,
);
</script>

<template>
    <Head title="Contracts" />

    <div class="py-6">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <IndexHeader
                title="Contracts"
                :create-href="contractsCreate.url()"
                create-label="Create contract"
                :can-create="permissions_meta.can_create"
                :export-href="exportHref"
                :can-export="permissions_meta.can_export"
            />

            <FilterBar
                v-model="filters"
                :fields="filterFields"
                @change="applyFilters"
            />

            <ContractTable
                v-model:selected="selectedIds"
                :contracts="contracts.data"
                :can-bulk-manage="permissions_meta.can_bulk_delete"
                @delete="deleteAction.request"
                @restore="restoreAction.request"
                @force-delete="forceDeleteAction.request"
                @bulk-delete="bulkDeleteAction.request"
                @bulk-restore="bulkRestoreAction.request"
            />

            <Pagination
                :meta="contracts.meta"
                :links="contracts.links"
                resource-label="contracts"
            />
        </div>

        <ConfirmDialog
            v-model:open="deleteAction.open"
            title="Delete contract"
            description="This contract will be moved to trash."
            confirm-label="Delete"
            :processing="deleteAction.processing"
            @confirm="deleteAction.confirm"
        />

        <ConfirmDialog
            v-model:open="restoreAction.open"
            title="Restore contract"
            description="This contract will be restored."
            confirm-label="Restore"
            :processing="restoreAction.processing"
            @confirm="restoreAction.confirm"
        />

        <ConfirmDialog
            v-model:open="forceDeleteAction.open"
            title="Delete permanently"
            description="This contract will be permanently deleted. This cannot be undone."
            confirm-label="Delete permanently"
            :processing="forceDeleteAction.processing"
            @confirm="forceDeleteAction.confirm"
        />

        <ConfirmDialog
            v-model:open="bulkDeleteAction.open"
            title="Delete contracts"
            :description="`${bulkDeleteAction.ids.length} draft contract(s) will be moved to trash.`"
            confirm-label="Delete"
            :processing="bulkDeleteAction.processing"
            @confirm="bulkDeleteAction.confirm"
        />

        <ConfirmDialog
            v-model:open="bulkRestoreAction.open"
            title="Restore contracts"
            :description="`${bulkRestoreAction.ids.length} contract(s) will be restored.`"
            confirm-label="Restore"
            :processing="bulkRestoreAction.processing"
            @confirm="bulkRestoreAction.confirm"
        />
    </div>
</template>
