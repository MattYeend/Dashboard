<script setup lang="ts">
interface VisibilityFilter {
    visibility: '' | 'public' | 'internal';
    is_faq: boolean;
}

const props = defineProps<{
    modelValue: VisibilityFilter;
}>();

const emit = defineEmits<{
    'update:modelValue': [value: VisibilityFilter];
}>();

function onVisibilityChange(event: Event): void {
    emit('update:modelValue', {
        ...props.modelValue,
        visibility: (event.target as HTMLSelectElement)
            .value as VisibilityFilter['visibility'],
    });
}

function onFaqChange(event: Event): void {
    emit('update:modelValue', {
        ...props.modelValue,
        is_faq: (event.target as HTMLInputElement).checked,
    });
}
</script>

<template>
    <div class="flex flex-wrap items-center gap-4">
        <label class="flex items-center gap-2 text-sm">
            Visibility
            <select
                :value="modelValue.visibility"
                class="rounded-md border px-2 py-1"
                @change="onVisibilityChange"
            >
                <option value="">All</option>
                <option value="public">Public</option>
                <option value="internal">Internal</option>
            </select>
        </label>

        <label class="flex items-center gap-2 text-sm">
            <input
                type="checkbox"
                :checked="modelValue.is_faq"
                @change="onFaqChange"
            />
            FAQs only
        </label>
    </div>
</template>
