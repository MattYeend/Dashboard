<script setup lang="ts">
import type { Contract } from '@/types';

defineProps<{
    contract: Contract;
}>();
</script>

<template>
    <dl class="grid gap-4 sm:grid-cols-2">
        <div>
            <dt class="text-xs text-gray-400">Title</dt>
            <dd class="mt-1 text-sm">{{ contract.title }}</dd>
        </div>
        <div>
            <dt class="text-xs text-gray-400">
                {{ contract.contractable_type_label ?? 'Party' }}
            </dt>
            <dd class="mt-1 text-sm">
                {{ contract.contractable_name ?? '-' }}
            </dd>
        </div>
        <div>
            <dt class="text-xs text-gray-400">Owner</dt>
            <dd class="mt-1 text-sm">{{ contract.owner?.name ?? '-' }}</dd>
        </div>
        <div class="sm:col-span-2">
            <dt class="text-xs text-gray-400">Description</dt>
            <dd class="mt-1 text-sm whitespace-pre-line">
                {{ contract.description ?? '-' }}
            </dd>
        </div>
    </dl>
</template>
