<script setup lang="ts">
import type { ContractStatus } from '@/types';
import ContractStatusBadge from './ContractStatusBadge.vue';

defineProps<{
    contractStatus: ContractStatus;
}>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Colours</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-400">Border colour</dt>
                <dd class="text-sm">{{ contractStatus.background_colour }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Text colour</dt>
                <dd class="text-sm">{{ contractStatus.text_colour }}</dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs text-gray-400">Preview</dt>
                <dd class="mt-1 text-sm">
                    <ContractStatusBadge :status="contractStatus" />
                </dd>
            </div>
        </dl>
    </div>
</template>
