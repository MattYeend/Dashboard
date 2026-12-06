<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import type { Timesheet, TimeEntryWorkItemType } from '@/types';
import type { TimesheetWeekGridData } from '@/types/forms';
import TimesheetStatusBar from './components/TimesheetStatusBar.vue';
import TimesheetWeekEditor from './components/TimesheetWeekEditor.vue';
import TimesheetWeekNavigation from './components/TimesheetWeekNavigation.vue';

interface Props {
    week_start: string;
    previous_week: string;
    next_week: string;
    timesheet: Timesheet | null;
    is_deleted: boolean;
    grid: TimesheetWeekGridData;
    work_item_types: TimeEntryWorkItemType[];
    can_edit: boolean;
    can_submit: boolean;
}

defineProps<Props>();

const hasUnsavedChanges = ref(false);
</script>

<template>
    <Head title="My Timesheet" />

    <div class="py-6">
        <div class="mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            <TimesheetWeekNavigation
                :week-start="week_start"
                :previous-week="previous_week"
                :next-week="next_week"
            />

            <p v-if="is_deleted" class="text-sm text-destructive">
                The timesheet for this week was deleted. Restore it before
                making changes.
            </p>

            <TimesheetStatusBar
                :timesheet="timesheet"
                :can-submit="can_submit"
                :has-unsaved-changes="hasUnsavedChanges"
            />

            <!-- Keyed by week so form state never carries across weeks. -->
            <TimesheetWeekEditor
                :key="week_start"
                :week-start="week_start"
                :grid="grid"
                :work-item-types="work_item_types"
                :editable="can_edit"
                @dirty="hasUnsavedChanges = $event"
            />
        </div>
    </div>
</template>
