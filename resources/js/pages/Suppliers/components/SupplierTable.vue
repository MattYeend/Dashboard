<script setup lang="ts">
import BulkActionButton from '@/components/table/BulkActionButton.vue';
import ResourceTable from '@/components/table/ResourceTable.vue';
import type { ResourceTableColumn } from '@/components/table/ResourceTable.vue';
import RowActions from '@/components/table/RowActions.vue';
import {
    edit as suppliersEdit,
    show as suppliersShow,
} from '@/routes/suppliers';
import type { Supplier } from '@/types';

defineProps<{
    suppliers: Supplier[];
}>();

const selected = defineModel<Array<number | string>>('selected', {
    required: true,
});

const emit = defineEmits<{
    delete: [id: number];
    bulkDelete: [ids: Array<number | string>];
}>();

const columns: ResourceTableColumn[] = [
    { key: 'supplier_number', label: 'Supplier number' },
    { key: 'name', label: 'Name' },
    { key: 'email', label: 'Email' },
    { key: 'accountManager', label: 'Account manager' },
    { key: 'is_active', label: 'Active' },
];
</script>

<template>
    <ResourceTable
        v-model:selected="selected"
        :rows="suppliers"
        :columns="columns"
        row-key="id"
        selectable
        empty-message="No suppliers found."
    >
        <template #bulk-actions="{ selected: selection }">
            <BulkActionButton @click="emit('bulkDelete', selection)">
                Delete selected
            </BulkActionButton>
        </template>

        <template #cell-name="{ row }">
            <span class="font-medium text-gray-300">{{ row.name }}</span>
        </template>

        <template #cell-email="{ row }">
            {{ row.email ?? '-' }}
        </template>

        <template #cell-accountManager="{ row }">
            {{ row.accountManager?.name ?? '-' }}
        </template>

        <template #cell-is_active="{ row }">
            {{ row.is_active ? 'Yes' : 'No' }}
        </template>

        <template #actions="{ row }">
            <span v-if="row.deleted_at">Deleted</span>
            <RowActions
                v-else
                :show-href="suppliersShow.url(row.id)"
                :edit-href="suppliersEdit.url(row.id)"
                @delete="emit('delete', row.id)"
            />
        </template>
    </ResourceTable>
</template>
