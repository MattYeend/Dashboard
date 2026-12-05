<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { nullIfBlank, numberOrNull } from '@/lib/forms';
import {
    show as timeEntriesShow,
    update as timeEntriesUpdate,
} from '@/routes/time-entries';
import type { TimeEntry, TimeEntryWorkItemType } from '@/types';
import type { TimeEntryFormData } from '@/types/forms';
import TimeEntryForm from './components/TimeEntryForm.vue';

const props = defineProps<{
    timeEntry: TimeEntry;
    timeable_types: TimeEntryWorkItemType[];
}>();

const originalType = props.timeEntry.timeable_type ?? '';
const originalId = String(props.timeEntry.timeable_id);

const form = useForm<TimeEntryFormData>({
    timeable_type: originalType,
    timeable_id: originalId,
    entry_date: props.timeEntry.entry_date,
    duration_minutes: String(props.timeEntry.duration_minutes),
    description: props.timeEntry.description ?? '',
    is_billable: props.timeEntry.is_billable,
});

// An unchanged work item is left out, so an entry whose work item has since
// been deleted can still have its other fields corrected.
form.transform(({ timeable_type, timeable_id, ...data }) => ({
    ...data,
    ...(timeable_type === originalType && timeable_id === originalId
        ? {}
        : { timeable_type, timeable_id: numberOrNull(timeable_id) }),
    duration_minutes: numberOrNull(data.duration_minutes),
    description: nullIfBlank(data.description),
}));

function onFormUpdate(updated: TimeEntryFormData): void {
    Object.assign(form, updated);
}

function submit(): void {
    form.put(timeEntriesUpdate.url(props.timeEntry.id));
}
</script>

<template>
    <Head title="Edit time entry" />

    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Edit Time Entry
            </h1>
            <TimeEntryForm
                :form="form"
                :errors="form.errors"
                :work-item-types="timeable_types"
                :current-work-item="timeEntry.timeable"
                submit-label="Update Time Entry"
                :cancel-href="timeEntriesShow.url(timeEntry.id)"
                :processing="form.processing"
                @update:form="onFormUpdate"
                @submit="submit"
            />
        </div>
    </div>
</template>
