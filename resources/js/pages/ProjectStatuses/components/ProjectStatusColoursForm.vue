<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { ProjectStatusFormData } from '@/types/forms';

const props = defineProps<{
    form: ProjectStatusFormData;
    errors: Partial<Record<keyof ProjectStatusFormData, string>>;
}>();

const emit = defineEmits<{
    (e: 'update:form', value: ProjectStatusFormData): void;
}>();

function update<K extends keyof ProjectStatusFormData>(
    field: K,
    value: ProjectStatusFormData[K],
): void {
    emit('update:form', { ...props.form, [field]: value });
}
</script>

<template>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div>
            <Label for="background_colour"
                >Background colour
                <span class="text-destructive">*</span></Label
            >
            <Input
                id="background_colour"
                :model-value="form.background_colour"
                type="color"
                class="mt-1 block h-10 w-full"
                @update:model-value="
                    update('background_colour', $event as string)
                "
            />
            <InputError :message="errors.background_colour" />
        </div>

        <div>
            <Label for="text_colour"
                >Text colour <span class="text-destructive">*</span></Label
            >
            <Input
                id="text_colour"
                :model-value="form.text_colour"
                type="color"
                class="mt-1 block h-10 w-full"
                @update:model-value="update('text_colour', $event as string)"
            />
            <InputError :message="errors.text_colour" />
        </div>
    </div>
</template>
