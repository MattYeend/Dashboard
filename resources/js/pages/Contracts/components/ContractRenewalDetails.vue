<script setup lang="ts">
import { formatDate } from '@/lib/formatters';
import type { Contract } from '@/types';

defineProps<{
    contract: Contract;
}>();
</script>

<template>
    <dl class="grid gap-4 sm:grid-cols-2">
        <div>
            <dt class="text-xs text-gray-400">Renewal date</dt>
            <dd class="mt-1 text-sm">
                {{ formatDate(contract.renewal_date) }}
            </dd>
        </div>
        <div>
            <dt class="text-xs text-gray-400">Notice period (days)</dt>
            <dd class="mt-1 text-sm">
                {{ contract.notice_period_days ?? '-' }}
            </dd>
        </div>
        <div>
            <dt class="text-xs text-gray-400">Renews automatically</dt>
            <dd class="mt-1 text-sm">
                {{ contract.auto_renews ? 'Yes' : 'No' }}
            </dd>
        </div>
        <div>
            <dt class="text-xs text-gray-400">Renewal term (months)</dt>
            <dd class="mt-1 text-sm">
                {{ contract.renewal_term_months ?? '-' }}
            </dd>
        </div>
    </dl>
</template>
