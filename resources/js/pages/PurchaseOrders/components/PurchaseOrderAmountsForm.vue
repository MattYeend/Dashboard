<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { PurchaseOrderFormData } from '@/types/forms';

const props = defineProps<{
    form: PurchaseOrderFormData;
    errors: Partial<Record<keyof PurchaseOrderFormData, string>>;
}>();

const emit = defineEmits<{
    (e: 'update:form', value: PurchaseOrderFormData): void;
}>();

function update<K extends keyof PurchaseOrderFormData>(
    field: K,
    value: PurchaseOrderFormData[K],
): void {
    emit('update:form', { ...props.form, [field]: value });
}
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <Label for="currency">Currency</Label>
            <Input
                id="currency"
                :model-value="form.currency"
                type="text"
                maxlength="3"
                class="mt-1 block w-full uppercase"
                placeholder="GBP"
                @update:model-value="update('currency', String($event))"
            />
            <InputError :message="errors.currency" />
        </div>

        <div>
            <Label for="discount_amount">Discount</Label>
            <Input
                id="discount_amount"
                :model-value="form.discount_amount"
                type="number"
                step="0.01"
                min="0"
                class="mt-1 block w-full"
                @update:model-value="update('discount_amount', String($event))"
            />
            <InputError :message="errors.discount_amount" />
        </div>

        <p class="text-sm text-gray-400 sm:col-span-2">
            The subtotal, tax and total are calculated from the order lines when
            you save.
        </p>
    </div>
</template>
