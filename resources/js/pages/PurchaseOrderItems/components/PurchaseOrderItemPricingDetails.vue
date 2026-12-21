<script setup lang="ts">
import type { PurchaseOrderItem } from '@/types';

defineProps<{
    purchaseOrderItem: PurchaseOrderItem;
}>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Pricing</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-400">Quantity</dt>
                <dd class="text-sm">{{ purchaseOrderItem.quantity }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Unit cost</dt>
                <dd class="text-sm">{{ purchaseOrderItem.unit_price }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Tax rate (%)</dt>
                <dd class="text-sm">{{ purchaseOrderItem.tax_rate ?? '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Line tax</dt>
                <dd class="text-sm">{{ purchaseOrderItem.line_tax ?? '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Line total</dt>
                <dd class="text-sm font-medium">
                    {{ purchaseOrderItem.line_total ?? '-' }}
                </dd>
            </div>
        </dl>
    </div>
</template>
