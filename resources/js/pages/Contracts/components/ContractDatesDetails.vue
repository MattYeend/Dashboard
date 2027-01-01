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
            <dt class="text-xs text-gray-400">Start date</dt>
            <dd class="mt-1 text-sm">{{ formatDate(contract.start_date) }}</dd>
        </div>
        <div>
            <dt class="text-xs text-gray-400">End date</dt>
            <dd class="mt-1 text-sm">
                {{
                    contract.end_date
                        ? formatDate(contract.end_date)
                        : 'Open-ended'
                }}
            </dd>
        </div>
        <div>
            <dt class="text-xs text-gray-400">Signed on</dt>
            <dd class="mt-1 text-sm">{{ formatDate(contract.signed_at) }}</dd>
        </div>
        <template v-if="contract.terminated_at">
            <div>
                <dt class="text-xs text-gray-400">Terminated on</dt>
                <dd class="mt-1 text-sm">
                    {{ formatDate(contract.terminated_at) }}
                </dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs text-gray-400">Termination reason</dt>
                <dd class="mt-1 text-sm whitespace-pre-line">
                    {{ contract.termination_reason ?? '-' }}
                </dd>
            </div>
        </template>
    </dl>
</template>
