<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import {
    destroy as expenseStatusesDestroy,
    edit as expenseStatusesEdit,
    index as expenseStatusesIndex,
} from '@/routes/expense-statuses';
import type { ExpenseStatus } from '@/types';
import ExpenseStatusAuditDetails from './components/ExpenseStatusAuditDetails.vue';
import ExpenseStatusBadge from './components/ExpenseStatusBadge.vue';
import ExpenseStatusBasicDetails from './components/ExpenseStatusBasicDetails.vue';
import ExpenseStatusColoursDetails from './components/ExpenseStatusColoursDetails.vue';

const props = defineProps<{
    expenseStatus: ExpenseStatus;
    canEdit?: boolean;
    canDelete?: boolean;
}>();

const deleteDialogOpen = ref(false);
const deleteProcessing = ref(false);

function destroy(): void {
    deleteProcessing.value = true;

    router.delete(expenseStatusesDestroy.url(props.expenseStatus.id), {
        onFinish: () => {
            deleteProcessing.value = false;
            deleteDialogOpen.value = false;
        },
    });
}
</script>

<template>
    <Head :title="expenseStatus.title" />

    <div class="py-6">
        <div class="mx-auto px-4 sm:px-6 lg:px-8">
            <div
                class="mb-6 flex flex-wrap items-center justify-between gap-4 border-b pb-4"
            >
                <div class="flex items-center gap-3">
                    <h1 class="text-2xl font-semibold text-gray-300">
                        {{ expenseStatus.title }}
                    </h1>
                    <ExpenseStatusBadge :status="expenseStatus" />
                </div>
                <div class="ml-auto flex flex-wrap gap-2">
                    <Button as-child variant="outline">
                        <Link :href="expenseStatusesIndex.url()">Back</Link>
                    </Button>
                    <Button v-if="canEdit" as-child>
                        <Link :href="expenseStatusesEdit.url(expenseStatus.id)"
                            >Edit</Link
                        >
                    </Button>
                    <button
                        v-if="canDelete"
                        type="button"
                        class="inline-flex items-center rounded-md px-4 py-2 text-sm font-medium text-red-600"
                        @click="deleteDialogOpen = true"
                    >
                        Delete
                    </button>
                </div>
            </div>

            <div class="space-y-6">
                <ExpenseStatusBasicDetails :expense-status="expenseStatus" />
                <ExpenseStatusColoursDetails :expense-status="expenseStatus" />
                <ExpenseStatusAuditDetails :expense-status="expenseStatus" />
            </div>
        </div>

        <ConfirmDialog
            v-model:open="deleteDialogOpen"
            title="Delete expense status"
            description="This expense status will be moved to trash."
            confirm-label="Delete"
            :processing="deleteProcessing"
            @confirm="destroy"
        />
    </div>
</template>
