<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { nullIfBlank } from '@/lib/forms';
import {
    show as contractStatusesShow,
    update as contractStatusesUpdate,
} from '@/routes/contract-statuses';
import type { ContractStatus } from '@/types';
import type { ContractStatusFormData } from '@/types/forms';
import ContractStatusForm from './components/ContractStatusForm.vue';

const props = defineProps<{
    contractStatus: ContractStatus;
}>();

const form = useForm<ContractStatusFormData>({
    title: props.contractStatus.title,
    description: props.contractStatus.description ?? '',
    background_colour: props.contractStatus.background_colour,
    text_colour: props.contractStatus.text_colour,
});

form.transform((data) => ({
    ...data,
    description: nullIfBlank(data.description),
}));

function onFormUpdate(updated: ContractStatusFormData): void {
    Object.assign(form, updated);
}

function submit(): void {
    form.put(contractStatusesUpdate.url(props.contractStatus.id));
}
</script>

<template>
    <Head :title="`Edit ${contractStatus.title}`" />

    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Edit Contract Status
            </h1>
            <ContractStatusForm
                :form="form"
                :is-system="contractStatus.is_system"
                :errors="form.errors"
                submit-label="Update Contract Status"
                :cancel-href="contractStatusesShow.url(contractStatus.id)"
                :processing="form.processing"
                @update:form="onFormUpdate"
                @submit="submit"
            />
        </div>
    </div>
</template>
