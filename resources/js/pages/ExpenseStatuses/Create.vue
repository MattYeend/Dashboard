<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { nullIfBlank } from '@/lib/forms';
import {
    index as expenseStatusesIndex,
    store as expenseStatusesStore,
} from '@/routes/expense-statuses';
import type { ExpenseStatusFormData } from '@/types/forms';
import ExpenseStatusForm from './components/ExpenseStatusForm.vue';

const form = useForm<ExpenseStatusFormData>({
    title: '',
    description: '',
    background_colour: '#e2e8f0',
    text_colour: '#1a202c',
});

form.transform((data) => ({
    ...data,
    description: nullIfBlank(data.description),
}));

function onFormUpdate(updated: ExpenseStatusFormData): void {
    Object.assign(form, updated);
}

function submit(): void {
    form.post(expenseStatusesStore.url());
}
</script>

<template>
    <Head title="Create expense status" />

    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Create Expense Status
            </h1>
            <ExpenseStatusForm
                :form="form"
                :errors="form.errors"
                submit-label="Create Expense Status"
                :cancel-href="expenseStatusesIndex.url()"
                :processing="form.processing"
                @update:form="onFormUpdate"
                @submit="submit"
            />
        </div>
    </div>
</template>
