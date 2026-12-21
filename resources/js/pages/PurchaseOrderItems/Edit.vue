<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { nullIfBlank, numberOrNull } from '@/lib/forms';
import {
    show as purchaseOrderItemsShow,
    update as purchaseOrderItemsUpdate,
} from '@/routes/purchase-orders/purchase-order-items';
import type { PurchaseOrderItem, SelectOption } from '@/types';
import type { PurchaseOrderItemFormData } from '@/types/forms';
import PurchaseOrderItemForm from './components/PurchaseOrderItemForm.vue';

const props = defineProps<{
    purchaseOrderItem: PurchaseOrderItem;
    productOptions: SelectOption[];
}>();

const routeParams = {
    purchaseOrder: props.purchaseOrderItem.purchase_order_id,
    purchaseOrderItem: props.purchaseOrderItem.id,
};

const form = useForm<PurchaseOrderItemFormData>({
    product_id: String(props.purchaseOrderItem.product_id ?? ''),
    position: String(props.purchaseOrderItem.position ?? ''),
    name: props.purchaseOrderItem.name,
    description: props.purchaseOrderItem.description ?? '',
    unit: props.purchaseOrderItem.unit ?? '',
    quantity: props.purchaseOrderItem.quantity,
    unit_price: props.purchaseOrderItem.unit_price,
    tax_rate: props.purchaseOrderItem.tax_rate ?? '0',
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
    form.put(purchaseOrderItemsUpdate.url(routeParams));
}
</script>

<template>
    <Head :title="`Edit ${purchaseOrderItem.name}`" />

    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Edit Purchase Order Item
            </h1>
            <PurchaseOrderItemForm
                :form="form"
                :errors="form.errors"
                :product-options="productOptions"
                submit-label="Update Purchase Order Item"
                :cancel-href="purchaseOrderItemsShow.url(routeParams)"
                :processing="form.processing"
                @update:form="onFormUpdate"
                @submit="submit"
            />
        </div>
    </div>
</template>
