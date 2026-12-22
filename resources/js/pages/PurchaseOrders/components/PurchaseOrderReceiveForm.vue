<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

import { Button } from '@/components/ui/button';
import type { PurchaseOrderItem } from '@/types';

const props = defineProps<{
    purchaseOrderId: number;
    items: PurchaseOrderItem[];
}>();

const form = useForm<{ items: Record<number, number> }>({
    items: Object.fromEntries(props.items.map((item) => [item.id, 0])),
});

const errors = computed(() =>
    Object.values(form.errors as Record<string, string>),
);
const hasQuantity = computed(() =>
    Object.values(form.items).some((quantity) => Number(quantity) > 0),
);

const outstanding = (item: PurchaseOrderItem): number =>
    Math.max(
        0,
        Math.round(
            (Number(item.quantity) - Number(item.quantity_received ?? 0)) * 100,
        ) / 100,
    );

const submit = (): void => {
    form.transform((data) => ({
        items: Object.fromEntries(
            Object.entries(data.items).filter(
                ([, quantity]) => Number(quantity) > 0,
            ),
        ),
    })).post(`/purchase-orders/${props.purchaseOrderId}/receive`, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
};
</script>

<template>
    <form class="space-y-3" @submit.prevent="submit">
        <div
            v-for="item in items"
            :key="item.id"
            class="flex flex-wrap items-center gap-3 text-sm"
        >
            <label :for="`receive-${item.id}`" class="min-w-48">
                {{ item.name }} ({{ outstanding(item) }} outstanding)
            </label>
            <input
                :id="`receive-${item.id}`"
                v-model.number="form.items[item.id]"
                type="number"
                min="0"
                step="0.01"
                :max="outstanding(item)"
                :disabled="outstanding(item) === 0 || form.processing"
                class="w-28 rounded border px-2 py-1"
            />
        </div>

        <p
            v-for="error in errors"
            :key="error"
            role="alert"
            class="text-sm text-red-600"
        >
            {{ error }}
        </p>

        <Button type="submit" :disabled="form.processing || !hasQuantity"
            >Receive goods</Button
        >
    </form>
</template>
