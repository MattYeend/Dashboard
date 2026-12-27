<script setup lang="ts">
import { computed } from 'vue';
import { formatDecimalMoney } from '@/lib/decimalMoney';
import type { Expense } from '@/types';

const props = defineProps<{
    expense: Expense;
    paymentMethods: Record<string, string>;
}>();

const currency = computed(() => props.expense.currency ?? 'GBP');
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Amounts</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-400">Net amount</dt>
                <dd class="text-sm">
                    {{ formatDecimalMoney(expense.amount, currency) }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Tax</dt>
                <dd class="text-sm">
                    {{ formatDecimalMoney(expense.tax_amount, currency) }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Total</dt>
                <dd class="text-sm">
                    {{ formatDecimalMoney(expense.total_amount, currency) }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Payment method</dt>
                <dd class="text-sm">
                    {{ paymentMethods[expense.payment_method ?? ''] ?? '-' }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Reimbursable</dt>
                <dd class="text-sm">
                    {{ expense.is_reimbursable ? 'Yes' : 'No' }}
                </dd>
            </div>
        </dl>
    </div>
</template>
