<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import ContractAuditDetails from '@/pages/Contracts/components/ContractAuditDetails.vue';
import ContractBasicDetails from '@/pages/Contracts/components/ContractBasicDetails.vue';
import ContractDatesDetails from '@/pages/Contracts/components/ContractDatesDetails.vue';
import ContractRenewalDetails from '@/pages/Contracts/components/ContractRenewalDetails.vue';
import ContractSignedCopies from '@/pages/Contracts/components/ContractSignedCopies.vue';
import ContractValueDetails from '@/pages/Contracts/components/ContractValueDetails.vue';
import ContractStatusBadge from '@/pages/ContractStatuses/components/ContractStatusBadge.vue';
import { destroy, edit, index } from '@/routes/contracts';
import type { Attachment, Contract, ContractAbilities } from '@/types';

const props = defineProps<{
    contract: Contract;
    attachments: Attachment[];
    abilities: ContractAbilities;
    billingFrequencies: Record<string, string>;
}>();

// Super admins pass every policy, so the workflow rules are checked here too.
const canEdit = computed(
    () =>
        props.abilities.update &&
        !props.contract.deleted_at &&
        ['draft', 'active'].includes(props.contract.status?.system_key ?? ''),
);
const canDelete = computed(
    () =>
        props.abilities.delete &&
        !props.contract.deleted_at &&
        props.contract.status?.system_key === 'draft',
);

const deleteDialogOpen = ref(false);
const deleteProcessing = ref(false);

function deleteContract(): void {
    deleteProcessing.value = true;

    router.delete(destroy.url(props.contract.id), {
        onFinish: () => {
            deleteProcessing.value = false;
            deleteDialogOpen.value = false;
        },
    });
}
</script>

<template>
    <Head :title="contract.contract_number" />

    <div class="py-6">
        <div class="mx-auto px-4 sm:px-6 lg:px-8">
            <div
                class="mb-6 flex flex-wrap items-center justify-between gap-4 border-b pb-4"
            >
                <div class="flex items-center gap-3">
                    <h1 class="text-2xl font-semibold text-gray-300">
                        {{ contract.contract_number }}
                    </h1>
                    <ContractStatusBadge :status="contract.status" />
                </div>
                <div class="ml-auto flex flex-wrap gap-2">
                    <Button as-child variant="outline">
                        <Link :href="index.url()">Back</Link>
                    </Button>
                    <Button v-if="canEdit" as-child>
                        <Link :href="edit.url(contract.id)">Edit</Link>
                    </Button>
                    <button
                        v-if="canDelete"
                        type="button"
                        class="rounded-md px-4 py-2 text-sm font-medium text-red-600"
                        @click="deleteDialogOpen = true"
                    >
                        Delete
                    </button>
                </div>
            </div>

            <div class="space-y-6">
                <section class="grid gap-4">
                    <h2 class="text-lg font-semibold">Basic details</h2>
                    <ContractBasicDetails :contract="contract" />
                </section>

                <section class="grid gap-4">
                    <h2 class="text-lg font-semibold">Dates</h2>
                    <ContractDatesDetails :contract="contract" />
                </section>

                <section class="grid gap-4">
                    <h2 class="text-lg font-semibold">Renewal</h2>
                    <ContractRenewalDetails :contract="contract" />
                </section>

                <section class="grid gap-4">
                    <h2 class="text-lg font-semibold">Value</h2>
                    <ContractValueDetails
                        :contract="contract"
                        :billing-frequencies="billingFrequencies"
                    />
                </section>

                <ContractSignedCopies
                    :contract-id="contract.id"
                    :attachments="attachments"
                    :can-upload="abilities.uploadSignedCopy"
                    :can-delete="abilities.deleteSignedCopy"
                />

                <section class="grid gap-4">
                    <h2 class="text-lg font-semibold">Audit</h2>
                    <ContractAuditDetails :contract="contract" />
                </section>
            </div>
        </div>

        <ConfirmDialog
            v-model:open="deleteDialogOpen"
            title="Delete contract"
            description="This contract will be moved to trash."
            confirm-label="Delete"
            :processing="deleteProcessing"
            @confirm="deleteContract"
        />
    </div>
</template>
