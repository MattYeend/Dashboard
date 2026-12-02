<script setup lang="ts">
import type { TimesheetStatus } from '@/types';

interface Props {
    timesheetStatus: TimesheetStatus;
}

defineProps<Props>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Basic details</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-400">Title</dt>
                <dd class="text-sm">{{ timesheetStatus.title }}</dd>
            </div>
            <div v-if="timesheetStatus.system_key">
                <dt class="text-xs text-gray-400">System key</dt>
                <dd class="text-sm">{{ timesheetStatus.system_key }}</dd>
            </div>
            <div v-if="timesheetStatus.is_system">
                <dt class="text-xs text-gray-400">Type</dt>
                <dd class="text-sm">
                    System status (cannot be edited or deleted)
                </dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs text-gray-400">Description</dt>
                <dd class="text-sm whitespace-pre-line">
                    {{ timesheetStatus.description ?? '-' }}
                </dd>
            </div>
        </dl>
    </div>
</template>
