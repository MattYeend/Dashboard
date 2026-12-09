<script setup lang="ts">
import type { KnowledgeBaseVisibility } from '@/types';

defineProps<{
    modelValue: KnowledgeBaseVisibility;
    canSetVisibility: boolean;
    error?: string;
}>();

const emit = defineEmits<{
    'update:modelValue': [value: KnowledgeBaseVisibility];
}>();

function onChange(event: Event): void {
    emit(
        'update:modelValue',
        (event.target as HTMLSelectElement).value as KnowledgeBaseVisibility,
    );
}
</script>

<template>
    <div class="space-y-1">
        <label class="text-sm font-medium" for="category-visibility"
            >Visibility</label
        >
        <select
            id="category-visibility"
            :value="modelValue"
            :disabled="!canSetVisibility"
            class="w-full rounded-md border px-2 py-1"
            @change="onChange"
        >
            <option value="internal">Internal (staff only)</option>
            <option value="public">Public (help centre)</option>
        </select>
        <p class="text-sm text-muted-foreground">
            Articles in an internal category are never shown on the public help
            centre.
        </p>
        <p v-if="!canSetVisibility" class="text-sm text-muted-foreground">
            You do not have permission to change visibility.
        </p>
        <p v-if="error" class="text-sm text-destructive">{{ error }}</p>
    </div>
</template>
