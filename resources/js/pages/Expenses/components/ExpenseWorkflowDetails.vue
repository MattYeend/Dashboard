<script setup lang="ts">
import { formatDateTime } from '@/lib/formatters';
import type { Expense } from '@/types';

defineProps<{
    expense: Expense;
}>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Workflow</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-400">Submitted at</dt>
                <dd class="text-sm">
                    {{ formatDateTime(expense.submitted_at) }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Approved at</dt>
                <dd class="text-sm">
                    {{ formatDateTime(expense.approved_at) }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Approved by</dt>
                <dd class="text-sm">
                    {{ expense.approver?.name ?? '-' }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Rejected at</dt>
                <dd class="text-sm">
                    {{ formatDateTime(expense.rejected_at) }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Reimbursed at</dt>
                <dd class="text-sm">
                    {{ formatDateTime(expense.reimbursed_at) }}
                </dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs text-gray-400">Rejection reason</dt>
                <dd class="text-sm">
                    {{ expense.rejection_reason ?? '-' }}
                </dd>
            </div>
        </dl>
    </div>
</template>
