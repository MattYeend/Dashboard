<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import BulkActionButton from '@/components/table/BulkActionButton.vue';
import ResourceTable from '@/components/table/ResourceTable.vue';
import type { ResourceTableColumn } from '@/components/table/ResourceTable.vue';
import RowActions from '@/components/table/RowActions.vue';
import { formatDecimalMoney } from '@/lib/decimalMoney';
import { formatDate } from '@/lib/formatters';
import ContractStatusBadge from '@/pages/ContractStatuses/components/ContractStatusBadge.vue';
import {
    edit as contractsEdit,
    show as contractsShow,
} from '@/routes/contracts';
import type { Contract } from '@/types';

const props = defineProps<{
    contracts: Contract[];
    /** Administrators only: bulk actions and trash management. */
    canBulkManage: boolean;
}>();

const selected = defineModel<Array<number | string>>('selected', {
    required: true,
});

const emit = defineEmits<{
    delete: [id: number];
    restore: [id: number];
    forceDelete: [id: number];
    bulkDelete: [ids: Array<number | string>];
    bulkRestore: [ids: Array<number | string>];
}>();

// Display rules only. The server still authorises every request.
function isContractEditable(contract: Contract): boolean {
    return (
        !contract.deleted_at &&
        ['draft', 'active'].includes(contract.status?.system_key ?? '')
    );
}

function isContractDeletable(contract: Contract): boolean {
    return !contract.deleted_at && contract.status?.system_key === 'draft';
}

const columns: ResourceTableColumn[] = [
    { key: 'contract_number', label: 'Contract number' },
    { key: 'title', label: 'Title' },
    { key: 'contractable_name', label: 'Party' },
    { key: 'owner', label: 'Owner' },
    { key: 'end_date', label: 'End date' },
    { key: 'renewal_date', label: 'Renewal date' },
    { key: 'value', label: 'Value' },
    { key: 'status', label: 'Status' },
];

/**
 * The server rolls back the whole batch if any row is refused, so only send
 * the rows the action can apply to.
 */
function matchingIds(
    ids: Array<number | string>,
    matches: (contract: Contract) => boolean,
): number[] {
    return props.contracts
        .filter((contract) => ids.includes(contract.id) && matches(contract))
        .map((contract) => contract.id);
}
</script>

<template>
    <ResourceTable
        v-model:selected="selected"
        :rows="contracts"
        :columns="columns"
        row-key="id"
        :selectable="canBulkManage"
        empty-message="No contracts found."
    >
        <template #bulk-actions="{ selected: selection }">
            <BulkActionButton
                @click="
                    emit(
                        'bulkDelete',
                        matchingIds(selection, isContractDeletable),
                    )
                "
            >
                Delete selected drafts
            </BulkActionButton>
            <BulkActionButton
                variant="neutral"
                @click="
                    emit(
                        'bulkRestore',
                        matchingIds(selection, (row) => !!row.deleted_at),
                    )
                "
            >
                Restore selected
            </BulkActionButton>
        </template>

        <template #cell-owner="{ row }">
            {{ row.owner?.name ?? '-' }}
        </template>

        <template #cell-end_date="{ row }">
            {{ formatDate(row.end_date) }}
        </template>

        <template #cell-renewal_date="{ row }">
            {{ formatDate(row.renewal_date) }}
        </template>

        <template #cell-value="{ row }">
            {{ formatDecimalMoney(row.value, row.currency) }}
        </template>

        <template #cell-status="{ row }">
            <ContractStatusBadge :status="row.status" />
        </template>

        <template #actions="{ row }">
            <template v-if="row.deleted_at">
                <RowActions
                    v-if="canBulkManage"
                    trashed
                    @restore="emit('restore', row.id)"
                    @force-delete="emit('forceDelete', row.id)"
                />
                <span v-else>Deleted</span>
            </template>
            <RowActions
                v-else-if="isContractDeletable(row)"
                :show-href="contractsShow.url(row.id)"
                :edit-href="contractsEdit.url(row.id)"
                @delete="emit('delete', row.id)"
            />
            <template v-else>
                <Link :href="contractsShow.url(row.id)">View</Link>
                <Link
                    v-if="isContractEditable(row)"
                    :href="contractsEdit.url(row.id)"
                >
                    Edit
                </Link>
            </template>
        </template>
    </ResourceTable>
</template>
