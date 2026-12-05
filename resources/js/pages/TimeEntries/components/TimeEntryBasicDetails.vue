<script setup lang="ts">
import { formatDate } from '@/lib/formatters';
import { formatMinutes } from '@/lib/timesheets';
import type { TimeEntry } from '@/types';

defineProps<{
    timeEntry: TimeEntry;
}>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Basic details</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-400">User</dt>
                <dd class="text-sm">{{ timeEntry.user?.name ?? '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Date</dt>
                <dd class="text-sm">{{ formatDate(timeEntry.entry_date) }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Duration</dt>
                <dd class="text-sm">
                    {{ formatMinutes(timeEntry.duration_minutes) }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Billable</dt>
                <dd class="text-sm">
                    {{ timeEntry.is_billable ? 'Yes' : 'No' }}
                </dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs text-gray-400">Description</dt>
                <dd class="text-sm whitespace-pre-line">
                    {{ timeEntry.description ?? '-' }}
                </dd>
            </div>
        </dl>
    </div>
</template>
