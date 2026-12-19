<script setup lang="ts">
import type { PurchaseOrder } from '@/types';

defineProps<{
    purchaseOrder: PurchaseOrder;
}>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Notes</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-400">Internal notes</dt>
                <dd class="text-sm whitespace-pre-line">
                    {{ purchaseOrder.notes ?? '-' }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Terms</dt>
                <dd class="text-sm whitespace-pre-line">
                    {{ purchaseOrder.terms ?? '-' }}
                </dd>
            </div>
        </dl>
    </div>
</template>
