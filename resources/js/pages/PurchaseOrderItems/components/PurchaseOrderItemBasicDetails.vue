<script setup lang="ts">
import type { PurchaseOrderItem } from '@/types';

defineProps<{
    purchaseOrderItem: PurchaseOrderItem;
}>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Basic details</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-400">Purchase order</dt>
                <dd class="text-sm">
                    {{ purchaseOrderItem.purchaseOrder?.po_number ?? '-' }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Product</dt>
                <dd class="text-sm">
                    {{ purchaseOrderItem.product?.name ?? '-' }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Position</dt>
                <dd class="text-sm">{{ purchaseOrderItem.position ?? '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Name</dt>
                <dd class="text-sm">{{ purchaseOrderItem.name }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Unit</dt>
                <dd class="text-sm">{{ purchaseOrderItem.unit ?? '-' }}</dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs text-gray-400">Description</dt>
                <dd class="text-sm whitespace-pre-line">
                    {{ purchaseOrderItem.description ?? '-' }}
                </dd>
            </div>
        </dl>
    </div>
</template>
