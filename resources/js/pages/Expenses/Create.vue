<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { nullIfBlank, numberOrNull } from '@/lib/forms';
import {
    index as expensesIndex,
    store as expensesStore,
} from '@/routes/expenses';
import type { ExpenseFormData, ExpenseFormOptions } from '@/types/forms';
import ExpenseForm from './components/ExpenseForm.vue';

const props = defineProps<ExpenseFormOptions>();

const form = useForm<ExpenseFormData>({
    description: '',
    category: '',
    supplier_id: '',
    purchase_order_id: '',
    incurred_on: '',
    amount: '',
    tax_amount: '0.00',
    currency: 'GBP',
    payment_method: '',
    is_reimbursable: true,
});

form.transform((data) => ({
    ...data,
    supplier_id: numberOrNull(data.supplier_id),
    purchase_order_id: numberOrNull(data.purchase_order_id),
    tax_amount: nullIfBlank(data.tax_amount),
    currency: nullIfBlank(data.currency),
    payment_method: nullIfBlank(data.payment_method),
}));

function onFormUpdate(updated: ExpenseFormData): void {
    Object.assign(form, updated);
}

function submit(): void {
    form.post(expensesStore.url());
}
</script>

<template>
    <Head title="Create expense" />

    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Create Expense
            </h1>
            <ExpenseForm
                :form="form"
                :errors="form.errors"
                :options="props"
                submit-label="Create Expense"
                :cancel-href="expensesIndex.url()"
                :processing="form.processing"
                @update:form="onFormUpdate"
                @submit="submit"
            />
        </div>
    </div>
</template>
