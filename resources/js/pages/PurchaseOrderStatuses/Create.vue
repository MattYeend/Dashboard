<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { nullIfBlank } from '@/lib/forms';
import {
    index as purchaseOrderStatusesIndex,
    store as purchaseOrderStatusesStore,
} from '@/routes/purchase-order-statuses';
import type { PurchaseOrderStatusFormData } from '@/types/forms';
import PurchaseOrderStatusForm from './components/PurchaseOrderStatusForm.vue';

const form = useForm<PurchaseOrderStatusFormData>({
    title: '',
    description: '',
    background_colour: '#e2e8f0',
    text_colour: '#1a202c',
});

form.transform((data) => ({
    ...data,
    description: nullIfBlank(data.description),
}));

function onFormUpdate(updated: PurchaseOrderStatusFormData): void {
    Object.assign(form, updated);
}

function submit(): void {
    form.post(purchaseOrderStatusesStore.url());
}
</script>

<template>
    <Head title="Create purchase order status" />

    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Create Purchase Order Status
            </h1>
            <PurchaseOrderStatusForm
                :form="form"
                :errors="form.errors"
                submit-label="Create Purchase Order Status"
                :cancel-href="purchaseOrderStatusesIndex.url()"
                :processing="form.processing"
                @update:form="onFormUpdate"
                @submit="submit"
            />
        </div>
    </div>
</template>
