<script setup lang="ts">
import type { PurchaseOrder } from '@/types';

defineProps<{
    purchaseOrder: PurchaseOrder;
}>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Amounts</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-400">Currency</dt>
                <dd class="text-sm">{{ purchaseOrder.currency ?? '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Subtotal</dt>
                <dd class="text-sm">{{ purchaseOrder.subtotal ?? '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Discount</dt>
                <dd class="text-sm">
                    {{ purchaseOrder.discount_amount ?? '-' }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Tax</dt>
                <dd class="text-sm">{{ purchaseOrder.tax_amount ?? '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Total</dt>
                <dd class="text-sm font-medium">
                    {{ purchaseOrder.total_amount ?? '-' }}
                </dd>
            </div>
        </dl>
    </div>
</template>
