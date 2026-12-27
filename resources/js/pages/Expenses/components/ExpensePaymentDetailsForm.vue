<script setup lang="ts">
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import type { ExpenseFormData } from '@/types/forms';
import ExpenseSelectField from './ExpenseSelectField.vue';

const props = defineProps<{
    form: ExpenseFormData;
    errors: Partial<Record<keyof ExpenseFormData, string>>;
    paymentMethods: Record<string, string>;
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

const paymentMethodOptions = computed(() =>
    Object.entries(props.paymentMethods).map(([value, label]) => ({
        value,
        label,
    })),
);
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <ExpenseSelectField
            id="payment_method"
            label="Payment method"
            placeholder="Select payment method"
            none-label="Not specified"
            :model-value="form.payment_method"
            :options="paymentMethodOptions"
            :error="errors.payment_method"
            @update:model-value="update('payment_method', $event)"
        />

        <div class="flex items-center gap-2">
            <Checkbox
                id="is_reimbursable"
                :model-value="form.is_reimbursable"
                @update:model-value="update('is_reimbursable', $event === true)"
            />
            <Label for="is_reimbursable">Reimbursable</Label>
            <InputError :message="errors.is_reimbursable" />
        </div>
    </div>
</template>
