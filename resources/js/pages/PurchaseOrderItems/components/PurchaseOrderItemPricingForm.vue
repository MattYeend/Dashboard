<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { PurchaseOrderItemFormData } from '@/types/forms';

const props = defineProps<{
    form: PurchaseOrderItemFormData;
    errors: Partial<Record<keyof PurchaseOrderItemFormData, string>>;
}>();

const emit = defineEmits<{
    (e: 'update:form', value: PurchaseOrderItemFormData): void;
}>();

function update<K extends keyof PurchaseOrderItemFormData>(
    field: K,
    value: PurchaseOrderItemFormData[K],
): void {
    emit('update:form', { ...props.form, [field]: value });
}
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <Label for="quantity"
                >Quantity <span class="text-destructive">*</span></Label
            >
            <Input
                id="quantity"
                :model-value="form.quantity"
                type="number"
                step="0.01"
                min="0"
                class="mt-1 block w-full"
                @update:model-value="update('quantity', String($event))"
            />
            <InputError :message="errors.quantity" />
        </div>

        <div>
            <Label for="unit_price"
                >Unit cost <span class="text-destructive">*</span></Label
            >
            <Input
                id="unit_price"
                :model-value="form.unit_price"
                type="number"
                step="0.01"
                min="0"
                class="mt-1 block w-full"
                @update:model-value="update('unit_price', String($event))"
            />
            <InputError :message="errors.unit_price" />
        </div>

        <div>
            <Label for="tax_rate">Tax rate (%)</Label>
            <Input
                id="tax_rate"
                :model-value="form.tax_rate"
                type="number"
                step="0.01"
                min="0"
                class="mt-1 block w-full"
                @update:model-value="update('tax_rate', String($event))"
            />
            <InputError :message="errors.tax_rate" />
        </div>

        <p class="text-sm text-gray-400 sm:col-span-2">
            The line total and line tax are calculated when you save. The
            received quantity is recorded when goods are received.
        </p>
    </div>
</template>
