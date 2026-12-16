<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { nullIfBlank, numberOrNull } from '@/lib/forms';
import {
    index as suppliersIndex,
    store as suppliersStore,
} from '@/routes/suppliers';
import type { SelectOption } from '@/types';
import type { SupplierFormData } from '@/types/forms';
import SupplierForm from './components/SupplierForm.vue';

defineProps<{
    accountManagerOptions: SelectOption[];
}>();

const form = useForm<SupplierFormData>({
    name: '',
    email: '',
    phone: '',
    website: '',
    account_manager_id: '',
    is_active: true,
    notes: '',
    vat_number: '',
    registration_number: '',
    account_reference: '',
    payment_terms_days: '',
    currency: 'GBP',
});

form.transform((data) => ({
    ...data,
    email: nullIfBlank(data.email),
    phone: nullIfBlank(data.phone),
    website: nullIfBlank(data.website),
    account_manager_id: numberOrNull(data.account_manager_id),
    notes: nullIfBlank(data.notes),
    vat_number: nullIfBlank(data.vat_number),
    registration_number: nullIfBlank(data.registration_number),
    account_reference: nullIfBlank(data.account_reference),
    payment_terms_days: numberOrNull(data.payment_terms_days),
    currency: nullIfBlank(data.currency),
}));

function onFormUpdate(updated: SupplierFormData): void {
    Object.assign(form, updated);
}

function submit(): void {
    form.post(suppliersStore.url());
}
</script>

<template>
    <Head title="Create supplier" />

    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Create Supplier
            </h1>
            <SupplierForm
                :form="form"
                :errors="form.errors"
                :account-manager-options="accountManagerOptions"
                submit-label="Create Supplier"
                :cancel-href="suppliersIndex.url()"
                :processing="form.processing"
                @update:form="onFormUpdate"
                @submit="submit"
            />
        </div>
    </div>
</template>
