<script setup lang="ts">
import type { KnowledgeBaseVisibility } from '@/types';

interface VisibilityValue {
    visibility: KnowledgeBaseVisibility;
    is_faq: boolean;
}

const props = defineProps<{
    modelValue: VisibilityValue;
    canPublish: boolean;
    internalCategoryNames?: string[];
    errors?: Partial<Record<'visibility' | 'is_faq' | 'categories', string>>;
}>();

const emit = defineEmits<{
    'update:modelValue': [value: VisibilityValue];
}>();

function update(patch: Partial<VisibilityValue>): void {
    emit('update:modelValue', { ...props.modelValue, ...patch });
}

function onFaqChange(event: Event): void {
    update({ is_faq: (event.target as HTMLInputElement).checked });
}
</script>

<template>
    <div class="space-y-4">
        <fieldset class="space-y-2" :disabled="!canPublish">
            <legend class="text-sm font-medium">Visibility</legend>

            <label class="flex items-center gap-2 text-sm">
                <input
                    type="radio"
                    name="visibility"
                    value="internal"
                    :checked="modelValue.visibility === 'internal'"
                    @change="update({ visibility: 'internal' })"
                />
                Internal (staff only)
            </label>

            <label class="flex items-center gap-2 text-sm">
                <input
                    type="radio"
                    name="visibility"
                    value="public"
                    :checked="modelValue.visibility === 'public'"
                    @change="update({ visibility: 'public' })"
                />
                Public (help centre)
            </label>

            <p class="text-sm text-muted-foreground">
                Public articles must only be in public categories.
            </p>
            <p
                v-if="
                    modelValue.visibility === 'public' &&
                    internalCategoryNames?.length
                "
                class="text-sm text-destructive"
            >
                This article cannot be public while it is in an internal
                category: {{ internalCategoryNames.join(', ') }}.
            </p>
            <p v-if="!canPublish" class="text-sm text-muted-foreground">
                You do not have permission to change visibility.
            </p>
            <p v-if="errors?.visibility" class="text-sm text-destructive">
                {{ errors.visibility }}
            </p>
            <p v-if="errors?.categories" class="text-sm text-destructive">
                {{ errors.categories }}
            </p>
        </fieldset>

        <div class="space-y-1">
            <label class="flex items-center gap-2 text-sm">
                <input
                    type="checkbox"
                    :checked="modelValue.is_faq"
                    @change="onFaqChange"
                />
                Show as a frequently asked question
            </label>
            <p v-if="errors?.is_faq" class="text-sm text-destructive">
                {{ errors.is_faq }}
            </p>
        </div>
    </div>
</template>
