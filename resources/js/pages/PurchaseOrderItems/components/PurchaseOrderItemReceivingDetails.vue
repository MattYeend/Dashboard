<script setup lang="ts">
import type { PurchaseOrderItem } from '@/types';

defineProps<{
    purchaseOrderItem: PurchaseOrderItem;
}>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Receiving</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-400">Quantity ordered</dt>
                <dd class="text-sm">{{ purchaseOrderItem.quantity }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Quantity received</dt>
                <dd class="text-sm">
                    {{ purchaseOrderItem.quantity_received ?? '0' }}
                </dd>
            </div>
        </dl>
    </div>
</template>
