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
            <dt class="text-xs text-gray-400">Created</dt>
            <dd class="mt-1 text-sm">
                {{ formatDate(contract.created_at) }} by
                {{ contract.creator?.name ?? 'System' }}
            </dd>
        </div>
        <div>
            <dt class="text-xs text-gray-400">Last updated</dt>
            <dd class="mt-1 text-sm">
                {{ formatDate(contract.updated_at) }} by
                {{ contract.updater?.name ?? 'System' }}
            </dd>
        </div>
        <div v-if="contract.restored_at">
            <dt class="text-xs text-gray-400">Restored</dt>
            <dd class="mt-1 text-sm">
                {{ formatDate(contract.restored_at) }} by
                {{ contract.restorer?.name ?? 'System' }}
            </dd>
        </div>
    </dl>
</template>
