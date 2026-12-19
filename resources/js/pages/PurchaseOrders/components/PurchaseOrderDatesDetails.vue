<script setup lang="ts">
import { formatDate } from '@/lib/formatters';
import type { PurchaseOrder } from '@/types';

defineProps<{
    purchaseOrder: PurchaseOrder;
}>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Dates</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-400">Order date</dt>
                <dd class="text-sm">
                    {{
                        purchaseOrder.ordered_at
                            ? formatDate(purchaseOrder.ordered_at)
                            : '-'
                    }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Expected delivery</dt>
                <dd class="text-sm">
                    {{
                        purchaseOrder.expected_at
                            ? formatDate(purchaseOrder.expected_at)
                            : '-'
                    }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Sent</dt>
                <dd class="text-sm">
                    {{
                        purchaseOrder.sent_at
                            ? formatDate(purchaseOrder.sent_at)
                            : '-'
                    }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Received</dt>
                <dd class="text-sm">
                    {{
                        purchaseOrder.received_at
                            ? formatDate(purchaseOrder.received_at)
                            : '-'
                    }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Cancelled</dt>
                <dd class="text-sm">
                    {{
                        purchaseOrder.cancelled_at
                            ? formatDate(purchaseOrder.cancelled_at)
                            : '-'
                    }}
                </dd>
            </div>
        </dl>
    </div>
</template>
