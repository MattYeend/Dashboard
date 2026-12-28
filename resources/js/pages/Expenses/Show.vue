<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import ExpenseStatusBadge from '@/pages/ExpenseStatuses/components/ExpenseStatusBadge.vue';
import {
    destroy as expensesDestroy,
    edit as expensesEdit,
    index as expensesIndex,
} from '@/routes/expenses';
import type { Attachment, Expense, ExpenseAbilities } from '@/types';
import ExpenseActions from './components/ExpenseActions.vue';
import ExpenseAmountsDetails from './components/ExpenseAmountsDetails.vue';
import ExpenseAuditDetails from './components/ExpenseAuditDetails.vue';
import ExpenseBasicDetails from './components/ExpenseBasicDetails.vue';
import ExpenseReceipts from './components/ExpenseReceipts.vue';
import ExpenseWorkflowDetails from './components/ExpenseWorkflowDetails.vue';

const props = defineProps<{
    expense: Expense;
    categories: Record<string, string>;
    paymentMethods: Record<string, string>;
    attachments: Attachment[];
    abilities: ExpenseAbilities;
}>();

/** Only draft and rejected expenses may be edited or deleted. */
const isOpen = computed(
    () =>
        !props.expense.deleted_at &&
        ['draft', 'rejected'].includes(props.expense.status?.system_key ?? ''),
);

const deleteDialogOpen = ref(false);
const deleteProcessing = ref(false);

function destroy(): void {
    deleteProcessing.value = true;

    router.delete(expensesDestroy.url(props.expense.id), {
        onFinish: () => {
            deleteProcessing.value = false;
            deleteDialogOpen.value = false;
        },
    });
}
</script>

<template>
    <Head :title="expense.reference" />

    <div class="py-6">
        <div class="mx-auto px-4 sm:px-6 lg:px-8">
            <div
                class="mb-6 flex flex-wrap items-center justify-between gap-4 border-b pb-4"
            >
                <div class="flex items-center gap-3">
                    <h1 class="text-2xl font-semibold text-gray-300">
                        {{ expense.reference }}
                    </h1>
                    <ExpenseStatusBadge :status="expense.status" />
                </div>
                <div class="ml-auto flex flex-wrap gap-2">
                    <Button as-child variant="outline">
                        <Link :href="expensesIndex.url()">Back</Link>
                    </Button>
                    <Button v-if="isOpen && abilities.update" as-child>
                        <Link :href="expensesEdit.url(expense.id)">Edit</Link>
                    </Button>
                    <button
                        v-if="isOpen && abilities.delete"
                        type="button"
                        class="inline-flex items-center rounded-md px-4 py-2 text-sm font-medium text-red-600"
                        @click="deleteDialogOpen = true"
                    >
                        Delete
                    </button>
                </div>
            </div>

            <div class="space-y-6">
                <ExpenseActions
                    :expense-id="expense.id"
                    :abilities="abilities"
                />
                <ExpenseBasicDetails
                    :expense="expense"
                    :categories="categories"
                />
                <ExpenseAmountsDetails
                    :expense="expense"
                    :payment-methods="paymentMethods"
                />
                <ExpenseReceipts
                    :expense-id="expense.id"
                    :attachments="attachments"
                    :can-upload="isOpen && abilities.uploadReceipt"
                    :can-delete="isOpen && abilities.deleteReceipt"
                />
                <ExpenseWorkflowDetails :expense="expense" />
                <ExpenseAuditDetails :expense="expense" />
            </div>
        </div>

        <ConfirmDialog
            v-model:open="deleteDialogOpen"
            title="Delete expense"
            description="This expense will be moved to trash."
            confirm-label="Delete"
            :processing="deleteProcessing"
            @confirm="destroy"
        />
    </div>
</template>
