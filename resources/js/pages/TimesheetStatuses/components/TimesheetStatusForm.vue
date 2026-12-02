<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { index as timesheetStatusesIndex } from '@/routes/timesheet-statuses';
import type { TimesheetStatusFormData } from '@/types/forms';
import TimesheetStatusBasicDetailsForm from './TimesheetStatusBasicDetailsForm.vue';
import TimesheetStatusColoursForm from './TimesheetStatusColoursForm.vue';

defineProps<{
    form: TimesheetStatusFormData;
    errors: Partial<Record<keyof TimesheetStatusFormData, string>>;
    submitLabel: string;
    processing: boolean;
}>();

const emit = defineEmits<{
    (e: 'submit'): void;
    (e: 'update:form', value: TimesheetStatusFormData): void;
}>();
</script>

<template>
    <form class="space-y-8" @submit.prevent="emit('submit')">
        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-300">Basic details</h2>
            <TimesheetStatusBasicDetailsForm
                :form="form"
                :errors="errors"
                @update:form="emit('update:form', $event)"
            />
        </section>

        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-300">Colours</h2>
            <TimesheetStatusColoursForm
                :form="form"
                :errors="errors"
                @update:form="emit('update:form', $event)"
            />
        </section>

        <div class="flex items-center justify-end space-x-3">
            <Button as-child variant="outline">
                <Link :href="timesheetStatusesIndex.url()">Cancel</Link>
            </Button>
            <Button type="submit" :disabled="processing">
                {{ submitLabel }}
            </Button>
        </div>
    </form>
</template>
