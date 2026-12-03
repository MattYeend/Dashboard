<script setup lang="ts">
import { formatDate } from '@/lib/formatters';
import { formatMinutes } from '@/lib/timesheets';
import type { Timesheet } from '@/types';
import TimesheetStatusPill from './TimesheetStatusPill.vue';

interface Props {
    timesheet: Timesheet;
}

defineProps<Props>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Basic details</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-400">User</dt>
                <dd class="text-sm">{{ timesheet.user?.name ?? '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Week</dt>
                <dd class="text-sm">
                    {{ formatDate(timesheet.week_start) }} to
                    {{ formatDate(timesheet.week_end) }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Total time</dt>
                <dd class="text-sm">
                    {{ formatMinutes(timesheet.total_minutes) }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Status</dt>
                <dd class="text-sm">
                    <TimesheetStatusPill :status="timesheet.status" />
                </dd>
            </div>
        </dl>
    </div>
</template>
