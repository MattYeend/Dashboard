<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { index as timesheetsIndex } from '@/routes/timesheets';
import type { TimesheetFormData } from '@/types/forms';
import TimesheetWeekDetailsForm from './TimesheetWeekDetailsForm.vue';

defineProps<{
    form: TimesheetFormData;
    errors: Partial<Record<keyof TimesheetFormData, string>>;
    submitLabel: string;
    processing: boolean;
}>();

const emit = defineEmits<{
    (e: 'submit'): void;
    (e: 'update:form', value: TimesheetFormData): void;
}>();
</script>

<template>
    <form class="space-y-8" @submit.prevent="emit('submit')">
        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-300">Week</h2>
            <TimesheetWeekDetailsForm
                :form="form"
                :errors="errors"
                @update:form="emit('update:form', $event)"
            />
        </section>

        <div class="flex items-center justify-end space-x-3">
            <Button as-child variant="outline">
                <Link :href="timesheetsIndex.url()">Cancel</Link>
            </Button>
            <Button type="submit" :disabled="processing">
                {{ submitLabel }}
            </Button>
        </div>
    </form>
</template>
