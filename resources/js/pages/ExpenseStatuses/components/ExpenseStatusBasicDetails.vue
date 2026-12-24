<script setup lang="ts">
import type { ExpenseStatus } from '@/types';

defineProps<{
    expenseStatus: ExpenseStatus;
}>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Basic details</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-400">Title</dt>
                <dd class="text-sm">{{ expenseStatus.title }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">System key</dt>
                <dd class="text-sm">{{ expenseStatus.system_key ?? '-' }}</dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs text-gray-400">Description</dt>
                <dd class="text-sm whitespace-pre-line">
                    {{ expenseStatus.description ?? '-' }}
                </dd>
            </div>
        </dl>
    </div>
</template>
