<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { nullIfBlank } from '@/lib/forms';
import {
    show as purchaseOrderStatusesShow,
    update as purchaseOrderStatusesUpdate,
} from '@/routes/purchase-order-statuses';
import type { PurchaseOrderStatus } from '@/types';
import type { PurchaseOrderStatusFormData } from '@/types/forms';
import PurchaseOrderStatusForm from './components/PurchaseOrderStatusForm.vue';

const props = defineProps<{
    purchaseOrderStatus: PurchaseOrderStatus;
}>();

const form = useForm<PurchaseOrderStatusFormData>({
    title: props.purchaseOrderStatus.title,
    description: props.purchaseOrderStatus.description ?? '',
    background_colour: props.purchaseOrderStatus.background_colour,
    text_colour: props.purchaseOrderStatus.text_colour,
});

form.transform((data) => ({
    ...data,
    description: nullIfBlank(data.description),
}));

function onFormUpdate(updated: PurchaseOrderStatusFormData): void {
    Object.assign(form, updated);
}

function submit(): void {
    form.put(purchaseOrderStatusesUpdate.url(props.purchaseOrderStatus.id));
}
</script>

<template>
    <Head :title="`Edit ${purchaseOrderStatus.title}`" />

    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Edit Purchase Order Status
            </h1>
            <PurchaseOrderStatusForm
                :form="form"
                :errors="form.errors"
                submit-label="Update Purchase Order Status"
                :cancel-href="
                    purchaseOrderStatusesShow.url(purchaseOrderStatus.id)
                "
                :processing="form.processing"
                @update:form="onFormUpdate"
                @submit="submit"
            />
        </div>
    </div>
</template>
