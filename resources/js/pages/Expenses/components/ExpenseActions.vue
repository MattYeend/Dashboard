<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { approve, reimburse, submit } from '@/routes/expenses';
import type { ExpenseAbilities } from '@/types';
import ExpenseRejectDialog from './ExpenseRejectDialog.vue';

const props = defineProps<{
    expenseId: number;
    abilities: ExpenseAbilities;
}>();

const processing = ref(false);
const rejectDialogOpen = ref(false);
const error = ref<string>();

const hasActions = computed(
    () =>
        props.abilities.submit ||
        props.abilities.approve ||
        props.abilities.reject ||
        props.abilities.reimburse,
);

function send(url: string): void {
    error.value = undefined;
    processing.value = true;

    router.post(
        url,
        {},
        {
            preserveScroll: true,
            onError: (errors) => {
                error.value = errors.receipt ?? errors.expense;
            },
            onFinish: () => {
                processing.value = false;
            },
        },
    );
}
</script>

<template>
    <div v-if="hasActions" class="space-y-2">
        <div class="flex flex-wrap gap-2">
            <Button
                v-if="abilities.submit"
                type="button"
                :disabled="processing"
                @click="send(submit.url(expenseId))"
            >
                Submit
            </Button>
            <Button
                v-if="abilities.approve"
                type="button"
                :disabled="processing"
                @click="send(approve.url(expenseId))"
            >
                Approve
            </Button>
            <Button
                v-if="abilities.reject"
                type="button"
                variant="outline"
                :disabled="processing"
                @click="rejectDialogOpen = true"
            >
                Reject
            </Button>
            <Button
                v-if="abilities.reimburse"
                type="button"
                :disabled="processing"
                @click="send(reimburse.url(expenseId))"
            >
                Mark as reimbursed
            </Button>
        </div>

        <InputError :message="error" />

        <ExpenseRejectDialog
            v-model:open="rejectDialogOpen"
            :expense-id="expenseId"
        />
    </div>
</template>
