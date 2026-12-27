<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { nullIfBlank, numberOrNull } from '@/lib/forms';
import {
    show as expensesShow,
    update as expensesUpdate,
} from '@/routes/expenses';
import type { Expense } from '@/types';
import type { ExpenseFormData, ExpenseFormOptions } from '@/types/forms';
import ExpenseForm from './components/ExpenseForm.vue';

const props = defineProps<ExpenseFormOptions & { expense: Expense }>();

const form = useForm<ExpenseFormData>({
    description: props.expense.description,
    category: props.expense.category,
    supplier_id: String(props.expense.supplier_id ?? ''),
    purchase_order_id: String(props.expense.purchase_order_id ?? ''),
    incurred_on: props.expense.incurred_on,
    amount: props.expense.amount,
    tax_amount: props.expense.tax_amount ?? '',
    currency: props.expense.currency ?? 'GBP',
    payment_method: props.expense.payment_method ?? '',
    is_reimbursable: props.expense.is_reimbursable,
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
    form.put(expensesUpdate.url(props.expense.id));
}
</script>

<template>
    <Head :title="`Edit ${expense.reference}`" />

    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Edit Expense
            </h1>
            <ExpenseForm
                :form="form"
                :errors="form.errors"
                :options="props"
                submit-label="Update Expense"
                :cancel-href="expensesShow.url(expense.id)"
                :processing="form.processing"
                @update:form="onFormUpdate"
                @submit="submit"
            />
        </div>
    </div>
</template>
