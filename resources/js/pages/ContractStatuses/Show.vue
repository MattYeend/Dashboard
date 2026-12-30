<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import {
    destroy as contractStatusesDestroy,
    edit as contractStatusesEdit,
    index as contractStatusesIndex,
} from '@/routes/contract-statuses';
import type { ContractStatus } from '@/types';
import ContractStatusAuditDetails from './components/ContractStatusAuditDetails.vue';
import ContractStatusBadge from './components/ContractStatusBadge.vue';
import ContractStatusBasicDetails from './components/ContractStatusBasicDetails.vue';
import ContractStatusColoursDetails from './components/ContractStatusColoursDetails.vue';

const props = defineProps<{
    contractStatus: ContractStatus;
    canEdit?: boolean;
    canDelete?: boolean;
}>();

const deleteDialogOpen = ref(false);
const deleteProcessing = ref(false);

function destroy(): void {
    deleteProcessing.value = true;

    router.delete(contractStatusesDestroy.url(props.contractStatus.id), {
        onFinish: () => {
            deleteProcessing.value = false;
            deleteDialogOpen.value = false;
        },
    });
}
</script>

<template>
    <Head :title="contractStatus.title" />

    <div class="py-6">
        <div class="mx-auto px-4 sm:px-6 lg:px-8">
            <div
                class="mb-6 flex flex-wrap items-center justify-between gap-4 border-b pb-4"
            >
                <div class="flex items-center gap-3">
                    <h1 class="text-2xl font-semibold text-gray-300">
                        {{ contractStatus.title }}
                    </h1>
                    <ContractStatusBadge :status="contractStatus" />
                </div>
                <div class="ml-auto flex flex-wrap gap-2">
                    <Button as-child variant="outline">
                        <Link :href="contractStatusesIndex.url()">Back</Link>
                    </Button>
                    <Button v-if="canEdit" as-child>
                        <Link
                            :href="contractStatusesEdit.url(contractStatus.id)"
                            >Edit</Link
                        >
                    </Button>
                    <button
                        v-if="canDelete && !contractStatus.is_system"
                        type="button"
                        class="inline-flex items-center rounded-md px-4 py-2 text-sm font-medium text-red-600"
                        @click="deleteDialogOpen = true"
                    >
                        Delete
                    </button>
                </div>
            </div>

            <div class="space-y-6">
                <ContractStatusBasicDetails :contract-status="contractStatus" />
                <ContractStatusColoursDetails
                    :contract-status="contractStatus"
                />
                <ContractStatusAuditDetails :contract-status="contractStatus" />
            </div>
        </div>

        <ConfirmDialog
            v-model:open="deleteDialogOpen"
            title="Delete contract status"
            description="This contract status will be moved to trash."
            confirm-label="Delete"
            :processing="deleteProcessing"
            @confirm="destroy"
        />
    </div>
</template>
