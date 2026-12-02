<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { store as timesheetStatusesStore } from '@/routes/timesheet-statuses';
import type { TimesheetStatusFormData } from '@/types/forms';
import TimesheetStatusForm from './components/TimesheetStatusForm.vue';

const form = useForm<TimesheetStatusFormData>({
    title: '',
    description: null,
    background_colour: '#e2e8f0',
    text_colour: '#1a202c',
});

function onFormUpdate(updated: TimesheetStatusFormData): void {
    Object.assign(form, updated);
}

function submit(): void {
    form.post(timesheetStatusesStore.url());
}
</script>

<template>
    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Create Timesheet Status
            </h1>
            <TimesheetStatusForm
                :form="form"
                :errors="form.errors"
                submit-label="Create Timesheet Status"
                :processing="form.processing"
                @update:form="onFormUpdate"
                @submit="submit"
            />
        </div>
    </div>
</template>
