<script setup lang="ts">
import { formatDate } from '@/lib/formatters';
import type { Expense } from '@/types';

defineProps<{
    expense: Expense;
    categories: Record<string, string>;
}>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Basic details</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-400">Claimant</dt>
                <dd class="text-sm">
                    {{ expense.claimant?.name ?? '-' }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Category</dt>
                <dd class="text-sm">
                    {{ categories[expense.category] ?? expense.category }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Supplier</dt>
                <dd class="text-sm">
                    {{ expense.supplier?.name ?? '-' }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Purchase order</dt>
                <dd class="text-sm">
                    {{ expense.purchaseOrder?.po_number ?? '-' }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Date incurred</dt>
                <dd class="text-sm">
                    {{ formatDate(expense.incurred_on) }}
                </dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs text-gray-400">Description</dt>
                <dd class="text-sm">
                    {{ expense.description }}
                </dd>
            </div>
        </dl>
    </div>
</template>
