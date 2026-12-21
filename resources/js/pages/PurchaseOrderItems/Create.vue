<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { nullIfBlank, numberOrNull } from '@/lib/forms';
import {
    index as purchaseOrderItemsIndex,
    store as purchaseOrderItemsStore,
} from '@/routes/purchase-orders/purchase-order-items';
import type { SelectOption } from '@/types';
import type { PurchaseOrderItemFormData } from '@/types/forms';
import PurchaseOrderItemForm from './components/PurchaseOrderItemForm.vue';

const props = defineProps<{
    purchaseOrder: { id: number; po_number: string };
    productOptions: SelectOption[];
}>();

const routeParams = { purchaseOrder: props.purchaseOrder.id };

const form = useForm<PurchaseOrderItemFormData>({
    product_id: '',
    position: '',
    name: '',
    description: '',
    unit: 'each',
    quantity: '1',
    unit_price: '0',
    tax_rate: '20',
});

form.transform((data) => ({
    ...data,
    product_id: numberOrNull(data.product_id),
    position: numberOrNull(data.position),
    description: nullIfBlank(data.description),
    unit: nullIfBlank(data.unit),
    tax_rate: numberOrNull(data.tax_rate),
}));

function onFormUpdate(updated: PurchaseOrderItemFormData): void {
    Object.assign(form, updated);
}

function submit(): void {
    form.post(purchaseOrderItemsStore.url(routeParams));
}
</script>

<template>
    <Head title="Create purchase order item" />

    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-1 text-2xl font-semibold text-gray-300">
                Create Purchase Order Item
            </h1>
            <p class="mb-6 text-sm text-gray-400">
                For purchase order {{ purchaseOrder.po_number }}
            </p>
            <PurchaseOrderItemForm
                :form="form"
                :errors="form.errors"
                :product-options="productOptions"
                submit-label="Create Purchase Order Item"
                :cancel-href="purchaseOrderItemsIndex.url(routeParams)"
                :processing="form.processing"
                @update:form="onFormUpdate"
                @submit="submit"
            />
        </div>
    </div>
</template>
