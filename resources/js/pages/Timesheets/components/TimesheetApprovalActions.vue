<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { approve } from '@/routes/timesheets';
import TimesheetRejectDialog from './TimesheetRejectDialog.vue';

const props = defineProps<{
    timesheetId: number;
}>();

const processing = ref(false);
const rejectDialogOpen = ref(false);
const error = ref<string>();

function approveTimesheet(): void {
    error.value = undefined;
    processing.value = true;

    router.post(
        approve.url(props.timesheetId),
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
    <div class="space-y-2">
        <div class="flex flex-wrap gap-2">
            <Button
                type="button"
                :disabled="processing"
                @click="approveTimesheet"
            >
                Approve
            </Button>
            <Button
                type="button"
                variant="outline"
                :disabled="processing"
                @click="rejectDialogOpen = true"
            >
                Reject
            </Button>
        </div>

        <InputError :message="error" />

        <TimesheetRejectDialog
            v-model:open="rejectDialogOpen"
            :timesheet-id="timesheetId"
        />
    </div>
</template>
