<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { nullIfBlank } from '@/lib/forms';
import {
    index as contractStatusesIndex,
    store as contractStatusesStore,
} from '@/routes/contract-statuses';
import type { ContractStatusFormData } from '@/types/forms';
import ContractStatusForm from './components/ContractStatusForm.vue';

const form = useForm<ContractStatusFormData>({
    title: '',
    description: '',
    background_colour: '#e2e8f0',
    text_colour: '#1a202c',
});

form.transform((data) => ({
    ...data,
    description: nullIfBlank(data.description),
}));

function onFormUpdate(updated: ContractStatusFormData): void {
    Object.assign(form, updated);
}

function submit(): void {
    form.post(contractStatusesStore.url());
}
</script>

<template>
    <Head title="Create contract status" />

    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Create Contract Status
            </h1>
            <ContractStatusForm
                :form="form"
                :errors="form.errors"
                submit-label="Create Contract Status"
                :cancel-href="contractStatusesIndex.url()"
                :processing="form.processing"
                @update:form="onFormUpdate"
                @submit="submit"
            />
        </div>
    </div>
</template>
