<script setup lang="ts">
import type { PurchaseOrder } from '@/types';

defineProps<{
    status?: PurchaseOrder['status'];
}>();
</script>

<template>
    <span
        v-if="status"
        class="inline-block rounded-md border-2 px-2 py-0.5 text-xs font-medium"
        :style="{
            color: status.text_colour ?? undefined,
            borderColor: status.background_colour ?? undefined,
        }"
    >
        {{ status.title }}
    </span>
    <span v-else>-</span>
</template>
