<script setup lang="ts">
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { ExpenseFormData } from '@/types/forms';
import ExpenseSelectField from './ExpenseSelectField.vue';

const props = defineProps<{
    form: ExpenseFormData;
    errors: Partial<Record<keyof ExpenseFormData, string>>;
    currencies: string[];
}>();

const emit = defineEmits<{
    (e: 'update:form', value: ExpenseFormData): void;
}>();

function update<K extends keyof ExpenseFormData>(
    field: K,
    value: ExpenseFormData[K],
): void {
    emit('update:form', { ...props.form, [field]: value });
}

const currencyOptions = computed(() =>
    props.currencies.map((currency) => ({ value: currency, label: currency })),
);
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-3">
        <div>
            <Label for="amount"
                >Net amount <span class="text-destructive">*</span></Label
            >
            <Input
                id="amount"
                :model-value="form.amount"
                type="number"
                step="0.01"
                min="0"
                max="9999999.99"
                class="mt-1 block w-full"
                @update:model-value="update('amount', String($event))"
            />
            <InputError :message="errors.amount" />
        </div>

        <div>
            <Label for="tax_amount">Tax</Label>
            <Input
                id="tax_amount"
                :model-value="form.tax_amount"
                type="number"
                step="0.01"
                min="0"
                max="9999999.99"
                class="mt-1 block w-full"
                @update:model-value="update('tax_amount', String($event))"
            />
            <InputError :message="errors.tax_amount" />
        </div>

        <ExpenseSelectField
            id="currency"
            label="Currency"
            placeholder="Select currency"
            :model-value="form.currency"
            :options="currencyOptions"
            :error="errors.currency"
            @update:model-value="update('currency', $event)"
        />

        <p class="text-sm text-gray-400 sm:col-span-3">
            The total is calculated when you save.
        </p>
    </div>
</template>
