<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { update as timesheetStatusesUpdate } from '@/routes/timesheet-statuses';
import type { TimesheetStatus } from '@/types';
import type { TimesheetStatusFormData } from '@/types/forms';
import TimesheetStatusForm from './components/TimesheetStatusForm.vue';

const props = defineProps<{
    timesheetStatus: TimesheetStatus;
}>();

const form = useForm<TimesheetStatusFormData>({
    title: props.timesheetStatus.title,
    description: props.timesheetStatus.description,
    background_colour: props.timesheetStatus.background_colour,
    text_colour: props.timesheetStatus.text_colour,
});

function onFormUpdate(updated: TimesheetStatusFormData): void {
    Object.assign(form, updated);
}

function submit(): void {
    form.put(timesheetStatusesUpdate.url(props.timesheetStatus.id));
}
</script>

<template>
    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Edit Timesheet Status
            </h1>
            <TimesheetStatusForm
                :form="form"
                :errors="form.errors"
                submit-label="Update Timesheet Status"
                :processing="form.processing"
                @update:form="onFormUpdate"
                @submit="submit"
            />
        </div>
    </div>
</template>
