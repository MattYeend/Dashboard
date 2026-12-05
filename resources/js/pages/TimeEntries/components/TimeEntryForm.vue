<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import type { TimeEntryWorkItem, TimeEntryWorkItemType } from '@/types';
import type { TimeEntryFormData } from '@/types/forms';
import TimeEntryDateDetailsForm from './TimeEntryDateDetailsForm.vue';
import TimeEntryDescriptionForm from './TimeEntryDescriptionForm.vue';
import TimeEntryWorkItemForm from './TimeEntryWorkItemForm.vue';

defineProps<{
    form: TimeEntryFormData;
    errors: Partial<Record<keyof TimeEntryFormData, string>>;
    workItemTypes: TimeEntryWorkItemType[];
    currentWorkItem?: TimeEntryWorkItem | null;
    submitLabel: string;
    cancelHref: string;
    processing: boolean;
}>();

const emit = defineEmits<{
    (e: 'submit'): void;
    (e: 'update:form', value: TimeEntryFormData): void;
}>();
</script>

<template>
    <form class="space-y-8" @submit.prevent="emit('submit')">
        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-300">Work item</h2>
            <TimeEntryWorkItemForm
                :form="form"
                :errors="errors"
                :work-item-types="workItemTypes"
                :current-work-item="currentWorkItem"
                @update:form="emit('update:form', $event)"
            />
        </section>

        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-300">Time</h2>
            <TimeEntryDateDetailsForm
                :form="form"
                :errors="errors"
                @update:form="emit('update:form', $event)"
            />
        </section>

        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-300">Details</h2>
            <TimeEntryDescriptionForm
                :form="form"
                :errors="errors"
                @update:form="emit('update:form', $event)"
            />
        </section>

        <div class="flex items-center justify-end space-x-3">
            <Button as-child variant="outline">
                <Link :href="cancelHref">Cancel</Link>
            </Button>
            <Button type="submit" :disabled="processing">
                {{ submitLabel }}
            </Button>
        </div>
    </form>
</template>
