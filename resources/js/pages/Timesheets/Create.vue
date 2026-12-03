<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { currentWeekStart } from '@/lib/timesheets';
import { store as timesheetsStore } from '@/routes/timesheets';
import type { TimesheetFormData } from '@/types/forms';
import TimesheetForm from './components/TimesheetForm.vue';

const form = useForm<TimesheetFormData>({
    week_start: currentWeekStart(),
});

function onFormUpdate(updated: TimesheetFormData): void {
    Object.assign(form, updated);
}

function submit(): void {
    form.post(timesheetsStore.url());
}
</script>

<template>
    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Create Timesheet
            </h1>
            <TimesheetForm
                :form="form"
                :errors="form.errors"
                submit-label="Create Timesheet"
                :processing="form.processing"
                @update:form="onFormUpdate"
                @submit="submit"
            />
        </div>
    </div>
</template>
