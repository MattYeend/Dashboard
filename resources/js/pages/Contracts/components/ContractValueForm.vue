<script setup lang="ts">
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ExpenseSelectField from '@/pages/Expenses/components/ExpenseSelectField.vue';
import type { ContractFormData } from '@/types/forms';

const props = defineProps<{
    errors: Partial<Record<keyof ContractFormData, string>>;
    billingFrequencies: Record<string, string>;
    currencies: string[];
}>();

const form = defineModel<ContractFormData>({ required: true });

const currencyOptions = computed(() =>
    props.currencies.map((currency) => ({ value: currency, label: currency })),
);

const frequencyOptions = computed(() =>
    Object.entries(props.billingFrequencies).map(([value, label]) => ({
        value,
        label,
    })),
);
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-3">
        <div class="grid content-start gap-2">
            <Label for="value">Value</Label>
            <Input
                id="value"
                v-model="form.value"
                type="number"
                step="0.01"
                min="0"
            />
            <InputError :message="errors.value" />
        </div>

        <ExpenseSelectField
            id="currency"
            v-model="form.currency"
            label="Currency"
            placeholder="Select a currency"
            :options="currencyOptions"
            :error="errors.currency"
        />

        <ExpenseSelectField
            id="billing_frequency"
            v-model="form.billing_frequency"
            label="Billing frequency"
            placeholder="Select a frequency"
            none-label="Not set"
            :options="frequencyOptions"
            :error="errors.billing_frequency"
        />
    </div>
</template>
