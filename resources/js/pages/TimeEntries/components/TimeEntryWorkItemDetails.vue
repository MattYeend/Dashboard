<script setup lang="ts">
import { formatDate } from '@/lib/formatters';
import { workItemLabel } from '@/lib/timeEntries';
import type { TimeEntry } from '@/types';

defineProps<{
    timeEntry: TimeEntry;
}>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Work item</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-400">Type</dt>
                <dd class="text-sm capitalize">
                    {{ timeEntry.timeable_type ?? '-' }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Work item</dt>
                <dd class="text-sm">{{ workItemLabel(timeEntry) }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Timesheet week</dt>
                <dd class="text-sm">
                    {{
                        timeEntry.timesheet
                            ? formatDate(timeEntry.timesheet.week_start)
                            : '-'
                    }}
                </dd>
            </div>
        </dl>
    </div>
</template>
