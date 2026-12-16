<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { SupplierFormData } from '@/types/forms';

const props = defineProps<{
    form: SupplierFormData;
    errors: Partial<Record<keyof SupplierFormData, string>>;
}>();

const emit = defineEmits<{
    (e: 'update:form', value: SupplierFormData): void;
}>();

function update<K extends keyof SupplierFormData>(
    field: K,
    value: SupplierFormData[K],
): void {
    emit('update:form', { ...props.form, [field]: value });
}
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <Label for="vat_number">VAT number</Label>
            <Input
                id="vat_number"
                :model-value="form.vat_number"
                type="text"
                maxlength="50"
                class="mt-1 block w-full"
                @update:model-value="update('vat_number', String($event))"
            />
            <InputError :message="errors.vat_number" />
        </div>

        <div>
            <Label for="registration_number">Company number</Label>
            <Input
                id="registration_number"
                :model-value="form.registration_number"
                type="text"
                maxlength="50"
                class="mt-1 block w-full"
                @update:model-value="
                    update('registration_number', String($event))
                "
            />
            <InputError :message="errors.registration_number" />
        </div>

        <div>
            <Label for="account_reference">Our account reference</Label>
            <Input
                id="account_reference"
                :model-value="form.account_reference"
                type="text"
                maxlength="100"
                class="mt-1 block w-full"
                @update:model-value="
                    update('account_reference', String($event))
                "
            />
            <InputError :message="errors.account_reference" />
        </div>

        <div>
            <Label for="payment_terms_days">Payment terms (days)</Label>
            <Input
                id="payment_terms_days"
                :model-value="form.payment_terms_days"
                type="number"
                min="0"
                step="1"
                class="mt-1 block w-full"
                @update:model-value="
                    update('payment_terms_days', String($event))
                "
            />
            <InputError :message="errors.payment_terms_days" />
        </div>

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
    </div>
</template>
