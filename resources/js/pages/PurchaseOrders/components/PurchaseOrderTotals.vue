<script setup lang="ts">
import type { PurchaseOrder } from '@/types';

const props = defineProps<{ order: PurchaseOrder }>();

const formatMoney = (value: string | null): string =>
    new Intl.NumberFormat('en-GB', {
        style: 'currency',
        currency: props.order.currency ?? 'GBP',
    }).format(Number(value ?? 0));
</script>

<template>
    <dl class="grid max-w-sm grid-cols-2 gap-x-4 gap-y-1 text-sm">
        <dt>Subtotal</dt>
        <dd class="text-right">{{ formatMoney(order.subtotal) }}</dd>
        <dt>Discount</dt>
        <dd class="text-right">{{ formatMoney(order.discount_amount) }}</dd>
        <dt>Tax</dt>
        <dd class="text-right">{{ formatMoney(order.tax_amount) }}</dd>
        <dt class="font-semibold">Total</dt>
        <dd class="text-right font-semibold">
            {{ formatMoney(order.total_amount) }}
        </dd>
    </dl>
</template>
