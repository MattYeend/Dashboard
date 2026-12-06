<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/formatters';
import {
    destroy as timesheetsDestroy,
    edit as timesheetsEdit,
    index as timesheetsIndex,
} from '@/routes/timesheets';
import type { Timesheet } from '@/types';
import type { TimesheetWeekGridData } from '@/types/forms';
import TimesheetApprovalActions from './components/TimesheetApprovalActions.vue';
import TimesheetApprovalDetails from './components/TimesheetApprovalDetails.vue';
import TimesheetAuditDetails from './components/TimesheetAuditDetails.vue';
import TimesheetBasicDetails from './components/TimesheetBasicDetails.vue';
import TimesheetReviewGrid from './components/TimesheetReviewGrid.vue';
import TimesheetStatusPill from './components/TimesheetStatusPill.vue';

interface Props {
    timesheet: Timesheet;
    canEdit?: boolean;
    canDelete?: boolean;
    canApprove?: boolean;
    grid: TimesheetWeekGridData;
}

const props = defineProps<Props>();

const deleteDialogOpen = ref(false);
const deleteProcessing = ref(false);

function requestDestroy(): void {
    if (!props.timesheet?.id) {
        return;
    }

    deleteDialogOpen.value = true;
}

function destroy(): void {
    if (!props.timesheet?.id) {
        return;
    }

    deleteProcessing.value = true;

    router.delete(timesheetsDestroy.url(props.timesheet.id), {
        onFinish: () => {
            deleteProcessing.value = false;
            deleteDialogOpen.value = false;
        },
    });
}
</script>

<template>
    <div class="py-6">
        <div class="mx-auto px-4 sm:px-6 lg:px-8">
            <div
                class="mb-6 flex flex-wrap items-center justify-between gap-4 border-b pb-4"
            >
                <div class="flex items-center gap-3">
                    <h1 class="text-2xl font-semibold text-gray-300">
                        Week of {{ formatDate(timesheet.week_start) }}
                    </h1>
                    <TimesheetStatusPill :status="timesheet.status" />
                </div>
                <div class="ml-auto flex flex-wrap gap-2">
                    <Button as-child variant="outline">
                        <Link :href="timesheetsIndex.url()">Back</Link>
                    </Button>
                    <Button v-if="canEdit" as-child>
                        <Link :href="timesheetsEdit.url(timesheet.id)"
                            >Edit</Link
                        >
                    </Button>
                    <button
                        v-if="canDelete"
                        type="button"
                        class="inline-flex items-center rounded-md px-4 py-2 text-sm font-medium text-red-600"
                        @click="requestDestroy"
                    >
                        Delete
                    </button>
                </div>
            </div>

            <div class="space-y-6">
                <TimesheetApprovalActions
                    v-if="canApprove"
                    :timesheet-id="timesheet.id"
                />
                <TimesheetBasicDetails :timesheet="timesheet" />
                <TimesheetReviewGrid :grid="grid" />
                <TimesheetApprovalDetails :timesheet="timesheet" />
                <TimesheetAuditDetails :timesheet="timesheet" />
            </div>
        </div>

        <ConfirmDialog
            v-model:open="deleteDialogOpen"
            title="Delete timesheet"
            description="This timesheet will be moved to trash."
            confirm-label="Delete"
            :processing="deleteProcessing"
            @confirm="destroy"
        />
    </div>
</template>
