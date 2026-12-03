<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { update as timesheetsUpdate } from '@/routes/timesheets';
import type { Timesheet } from '@/types';
import type { TimesheetFormData } from '@/types/forms';
import TimesheetForm from './components/TimesheetForm.vue';

const props = defineProps<{
    timesheet: Timesheet;
}>();

const form = useForm<TimesheetFormData>({
    week_start: props.timesheet.week_start.slice(0, 10),
});

function onFormUpdate(updated: TimesheetFormData): void {
    Object.assign(form, updated);
}

function submit(): void {
    form.put(timesheetsUpdate.url(props.timesheet.id));
}
</script>

<template>
    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Edit Timesheet
            </h1>
            <TimesheetForm
                :form="form"
                :errors="form.errors"
                submit-label="Update Timesheet"
                :processing="form.processing"
                @update:form="onFormUpdate"
                @submit="submit"
            />
        </div>
    </div>
</template>
