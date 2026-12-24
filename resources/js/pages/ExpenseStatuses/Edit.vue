<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { nullIfBlank } from '@/lib/forms';
import {
    show as expenseStatusesShow,
    update as expenseStatusesUpdate,
} from '@/routes/expense-statuses';
import type { ExpenseStatus } from '@/types';
import type { ExpenseStatusFormData } from '@/types/forms';
import ExpenseStatusForm from './components/ExpenseStatusForm.vue';

const props = defineProps<{
    expenseStatus: ExpenseStatus;
}>();

const form = useForm<ExpenseStatusFormData>({
    title: props.expenseStatus.title,
    description: props.expenseStatus.description ?? '',
    background_colour: props.expenseStatus.background_colour,
    text_colour: props.expenseStatus.text_colour,
});

form.transform((data) => ({
    ...data,
    description: nullIfBlank(data.description),
}));

function onFormUpdate(updated: ExpenseStatusFormData): void {
    Object.assign(form, updated);
}

function submit(): void {
    form.put(expenseStatusesUpdate.url(props.expenseStatus.id));
}
</script>

<template>
    <Head :title="`Edit ${expenseStatus.title}`" />

    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Edit Expense Status
            </h1>
            <ExpenseStatusForm
                :form="form"
                :errors="form.errors"
                submit-label="Update Expense Status"
                :cancel-href="expenseStatusesShow.url(expenseStatus.id)"
                :processing="form.processing"
                @update:form="onFormUpdate"
                @submit="submit"
            />
        </div>
    </div>
</template>
