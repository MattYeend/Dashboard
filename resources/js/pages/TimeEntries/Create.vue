<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { nullIfBlank, numberOrNull } from '@/lib/forms';
import { todayDate } from '@/lib/timeEntries';
import {
    index as timeEntriesIndex,
    store as timeEntriesStore,
} from '@/routes/time-entries';
import type { TimeEntryWorkItemType } from '@/types';
import type { TimeEntryFormData } from '@/types/forms';
import TimeEntryForm from './components/TimeEntryForm.vue';

defineProps<{
    timeable_types: TimeEntryWorkItemType[];
}>();

const form = useForm<TimeEntryFormData>({
    timeable_type: '',
    timeable_id: '',
    entry_date: todayDate(),
    duration_minutes: '',
    description: '',
    is_billable: true,
});

form.transform((data) => ({
    ...data,
    timeable_id: numberOrNull(data.timeable_id),
    duration_minutes: numberOrNull(data.duration_minutes),
    description: nullIfBlank(data.description),
}));

function onFormUpdate(updated: TimeEntryFormData): void {
    Object.assign(form, updated);
}

function submit(): void {
    form.post(timeEntriesStore.url());
}
</script>

<template>
    <Head title="Create time entry" />

    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Create Time Entry
            </h1>
            <TimeEntryForm
                :form="form"
                :errors="form.errors"
                :work-item-types="timeable_types"
                submit-label="Create Time Entry"
                :cancel-href="timeEntriesIndex.url()"
                :processing="form.processing"
                @update:form="onFormUpdate"
                @submit="submit"
            />
        </div>
    </div>
</template>
