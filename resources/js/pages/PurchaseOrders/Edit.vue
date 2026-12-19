<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { nullIfBlank, numberOrNull } from '@/lib/forms';
import {
    show as purchaseOrdersShow,
    update as purchaseOrdersUpdate,
} from '@/routes/purchase-orders';
import type { PurchaseOrder, SelectOption } from '@/types';
import type { PurchaseOrderFormData } from '@/types/forms';
import PurchaseOrderForm from './components/PurchaseOrderForm.vue';

const props = defineProps<{
    purchaseOrder: PurchaseOrder;
    supplierOptions: SelectOption[];
    buyerOptions: SelectOption[];
}>();

const form = useForm<PurchaseOrderFormData>({
    supplier_id: String(props.purchaseOrder.supplier_id),
    title: props.purchaseOrder.title,
    buyer_id: String(props.purchaseOrder.buyer_id ?? ''),
    description: props.purchaseOrder.description ?? '',
    notes: props.purchaseOrder.notes ?? '',
    terms: props.purchaseOrder.terms ?? '',
    currency: props.purchaseOrder.currency ?? '',
    discount_amount: props.purchaseOrder.discount_amount ?? '0',
    ordered_at: props.purchaseOrder.ordered_at?.slice(0, 10) ?? '',
    expected_at: props.purchaseOrder.expected_at?.slice(0, 10) ?? '',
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
    form.put(purchaseOrdersUpdate.url(props.purchaseOrder.id));
}
</script>

<template>
    <Head :title="`Edit ${purchaseOrder.po_number}`" />

    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Edit Purchase Order
            </h1>
            <PurchaseOrderForm
                :form="form"
                :errors="form.errors"
                :supplier-options="supplierOptions"
                :buyer-options="buyerOptions"
                submit-label="Update Purchase Order"
                :cancel-href="purchaseOrdersShow.url(purchaseOrder.id)"
                :processing="form.processing"
                @update:form="onFormUpdate"
                @submit="submit"
            />
        </div>
    </div>
</template>
