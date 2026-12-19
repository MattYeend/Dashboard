<script setup lang="ts">
import type { PurchaseOrder } from '@/types';
import PurchaseOrderStatusBadge from './PurchaseOrderStatusBadge.vue';

defineProps<{
    purchaseOrder: PurchaseOrder;
}>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Basic details</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-400">Purchase order number</dt>
                <dd class="text-sm">{{ purchaseOrder.po_number }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Status</dt>
                <dd class="text-sm">
                    <PurchaseOrderStatusBadge :status="purchaseOrder.status" />
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Supplier</dt>
                <dd class="text-sm">
                    {{ purchaseOrder.supplier?.name ?? '-' }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Reference</dt>
                <dd class="text-sm">{{ purchaseOrder.title }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Buyer</dt>
                <dd class="text-sm">{{ purchaseOrder.buyer?.name ?? '-' }}</dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs text-gray-400">Description</dt>
                <dd class="text-sm whitespace-pre-line">
                    {{ purchaseOrder.description ?? '-' }}
                </dd>
            </div>
        </dl>
    </div>
</template>
