<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { submit } from '@/routes/timesheets';
import type { Timesheet } from '@/types';
import TimesheetStatusPill from './TimesheetStatusPill.vue';

const props = defineProps<{
    timesheet: Timesheet | null;
    canSubmit: boolean;
    hasUnsavedChanges: boolean;
}>();

const processing = ref(false);
const error = ref<string>();

function submitTimesheet(): void {
    if (!props.timesheet) {
        return;
    }

    error.value = undefined;
    processing.value = true;

    router.post(
        submit.url(props.timesheet.id),
        {},
        {
            preserveScroll: true,
            onError: (errors) => {
                error.value = errors.timesheet;
            },
            onFinish: () => {
                processing.value = false;
            },
        },
    );
}
</script>

<template>
    <div class="space-y-3 rounded-lg border p-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <span class="text-sm text-gray-400">Status</span>
                <TimesheetStatusPill
                    v-if="timesheet"
                    :status="timesheet.status"
                />
                <span v-else class="text-sm">Not saved yet</span>
            </div>

            <Button
                type="button"
                :disabled="!canSubmit || hasUnsavedChanges || processing"
                @click="submitTimesheet"
            >
                Submit for approval
            </Button>
        </div>

        <p v-if="canSubmit && hasUnsavedChanges" class="text-sm text-gray-400">
            Save your changes before submitting.
        </p>

        <p
            v-if="timesheet?.rejection_reason"
            class="text-sm whitespace-pre-line text-destructive"
        >
            Rejected: {{ timesheet.rejection_reason }}
        </p>

        <InputError :message="error" />
    </div>
</template>
