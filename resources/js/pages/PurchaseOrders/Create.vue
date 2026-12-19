<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { nullIfBlank, numberOrNull } from '@/lib/forms';
import {
    index as purchaseOrdersIndex,
    store as purchaseOrdersStore,
} from '@/routes/purchase-orders';
import type { SelectOption } from '@/types';
import type { PurchaseOrderFormData } from '@/types/forms';
import PurchaseOrderForm from './components/PurchaseOrderForm.vue';

defineProps<{
    supplierOptions: SelectOption[];
    buyerOptions: SelectOption[];
}>();

const form = useForm<PurchaseOrderFormData>({
    supplier_id: '',
    title: '',
    buyer_id: '',
    description: '',
    notes: '',
    terms: '',
    currency: 'GBP',
    discount_amount: '0',
    ordered_at: '',
    expected_at: '',
});

form.transform((data) => ({
    ...data,
    supplier_id: numberOrNull(data.supplier_id),
    buyer_id: numberOrNull(data.buyer_id),
    description: nullIfBlank(data.description),
    notes: nullIfBlank(data.notes),
    terms: nullIfBlank(data.terms),
    currency: nullIfBlank(data.currency),
    discount_amount: numberOrNull(data.discount_amount) ?? 0,
    ordered_at: nullIfBlank(data.ordered_at),
    expected_at: nullIfBlank(data.expected_at),
}));

function onFormUpdate(updated: PurchaseOrderFormData): void {
    Object.assign(form, updated);
}

function submit(): void {
    form.post(purchaseOrdersStore.url());
}
</script>

<template>
    <Head title="Create purchase order" />

    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Create Purchase Order
            </h1>
            <PurchaseOrderForm
                :form="form"
                :errors="form.errors"
                :supplier-options="supplierOptions"
                :buyer-options="buyerOptions"
                submit-label="Create Purchase Order"
                :cancel-href="purchaseOrdersIndex.url()"
                :processing="form.processing"
                @update:form="onFormUpdate"
                @submit="submit"
            />
        </div>
    </div>
</template>
