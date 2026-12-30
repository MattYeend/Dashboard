<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import BulkActionButton from '@/components/table/BulkActionButton.vue';
import ResourceTable from '@/components/table/ResourceTable.vue';
import type { ResourceTableColumn } from '@/components/table/ResourceTable.vue';
import RowActions from '@/components/table/RowActions.vue';
import {
    edit as contractStatusesEdit,
    show as contractStatusesShow,
} from '@/routes/contract-statuses';
import type { ContractStatus } from '@/types';
import ContractStatusBadge from './ContractStatusBadge.vue';

defineProps<{
    contractStatuses: ContractStatus[];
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
    { key: 'system_key', label: 'System key' },
    { key: 'background_colour', label: 'Border colour' },
    { key: 'text_colour', label: 'Text colour' },
];
</script>

<template>
    <ResourceTable
        v-model:selected="selected"
        :rows="contractStatuses"
        :columns="columns"
        row-key="id"
        selectable
        empty-message="No contract statuses found."
    >
        <template #bulk-actions="{ selected: selection }">
            <BulkActionButton @click="emit('bulkDelete', selection)">
                Delete selected
            </BulkActionButton>
        </template>

        <template #cell-title="{ row }">
            <ContractStatusBadge :status="row" />
        </template>

        <template #cell-system_key="{ row }">
            {{ row.system_key ?? '-' }}
        </template>

        <template #actions="{ row }">
            <span v-if="row.deleted_at">Deleted</span>
            <template v-else-if="row.is_system">
                <Link :href="contractStatusesShow.url(row.id)">View</Link>
                <Link :href="contractStatusesEdit.url(row.id)">Edit</Link>
            </template>
            <RowActions
                v-else
                :show-href="contractStatusesShow.url(row.id)"
                :edit-href="contractStatusesEdit.url(row.id)"
                @delete="emit('delete', row.id)"
            />
        </template>
    </ResourceTable>
</template>
