<script setup lang="ts">
import type { PurchaseOrderStatus } from '@/types';

defineProps<{
    purchaseOrderStatus: PurchaseOrderStatus;
}>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Colours</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-400">Background colour</dt>
                <dd class="text-sm">
                    {{ purchaseOrderStatus.background_colour }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Text colour</dt>
                <dd class="text-sm">{{ purchaseOrderStatus.text_colour }}</dd>
            </div>
        </dl>
    </div>
</template>
