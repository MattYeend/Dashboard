<script setup lang="ts">
import { computed } from 'vue';
import { formatDecimalMoney } from '@/lib/decimalMoney';
import type { Contract } from '@/types';

const props = defineProps<{
    contract: Contract;
    billingFrequencies: Record<string, string>;
}>();

const frequency = computed(() => {
    const key = props.contract.billing_frequency;

    return key ? (props.billingFrequencies[key] ?? key) : '-';
});
</script>

<template>
    <dl class="grid gap-4 sm:grid-cols-2">
        <div>
            <dt class="text-xs text-gray-400">Value</dt>
            <dd class="mt-1 text-sm">
                {{ formatDecimalMoney(contract.value, contract.currency) }}
            </dd>
        </div>
        <div>
            <dt class="text-xs text-gray-400">Billing frequency</dt>
            <dd class="mt-1 text-sm">{{ frequency }}</dd>
        </div>
    </dl>
</template>
