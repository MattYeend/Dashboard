<script setup lang="ts">
import { formatDateTime } from '@/lib/dates';
import type { Timesheet } from '@/types';

interface Props {
    timesheet: Timesheet;
}

defineProps<Props>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Approval</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-400">Submitted at</dt>
                <dd class="text-sm">
                    {{ formatDateTime(timesheet.submitted_at) }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Approved at</dt>
                <dd class="text-sm">
                    {{ formatDateTime(timesheet.approved_at) }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Approved by</dt>
                <dd class="text-sm">{{ timesheet.approver?.name ?? '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Rejected at</dt>
                <dd class="text-sm">
                    {{ formatDateTime(timesheet.rejected_at) }}
                </dd>
            </div>
            <div v-if="timesheet.rejection_reason" class="sm:col-span-2">
                <dt class="text-xs text-gray-400">Rejection reason</dt>
                <dd class="text-sm whitespace-pre-line">
                    {{ timesheet.rejection_reason }}
                </dd>
            </div>
        </dl>
    </div>
</template>
