<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { nullIfBlank, numberOrNull } from '@/lib/forms';
import {
    show as suppliersShow,
    update as suppliersUpdate,
} from '@/routes/suppliers';
import type { SelectOption, Supplier } from '@/types';
import type { SupplierFormData } from '@/types/forms';
import SupplierForm from './components/SupplierForm.vue';

const props = defineProps<{
    supplier: Supplier;
    accountManagerOptions: SelectOption[];
}>();

const form = useForm<SupplierFormData>({
    name: props.supplier.name,
    email: props.supplier.email ?? '',
    phone: props.supplier.phone ?? '',
    website: props.supplier.website ?? '',
    account_manager_id: String(props.supplier.account_manager_id ?? ''),
    is_active: props.supplier.is_active,
    notes: props.supplier.notes ?? '',
    vat_number: props.supplier.vat_number ?? '',
    registration_number: props.supplier.registration_number ?? '',
    account_reference: props.supplier.account_reference ?? '',
    payment_terms_days: String(props.supplier.payment_terms_days ?? ''),
    currency: props.supplier.currency ?? '',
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
    form.put(suppliersUpdate.url(props.supplier.id));
}
</script>

<template>
    <Head :title="`Edit ${supplier.supplier_number}`" />

    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Edit Supplier
            </h1>
            <SupplierForm
                :form="form"
                :errors="form.errors"
                :account-manager-options="accountManagerOptions"
                submit-label="Update Supplier"
                :cancel-href="suppliersShow.url(supplier.id)"
                :processing="form.processing"
                @update:form="onFormUpdate"
                @submit="submit"
            />
        </div>
    </div>
</template>
