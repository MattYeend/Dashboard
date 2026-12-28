<script setup lang="ts">
import { Button } from '@/components/ui/button';

defineProps<{
    active: boolean;
}>();

const emit = defineEmits<{
    toggle: [];
}>();
</script>

<template>
    <div class="mb-4">
        <Button
            type="button"
            :variant="active ? 'default' : 'outline'"
            :aria-pressed="active"
            @click="emit('toggle')"
        >
            Waiting for approval
        </Button>
    </div>
</template>
