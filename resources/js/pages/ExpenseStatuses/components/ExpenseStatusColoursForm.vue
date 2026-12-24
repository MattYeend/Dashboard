<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { ExpenseStatusFormData } from '@/types/forms';
import ExpenseStatusBadge from './ExpenseStatusBadge.vue';

const props = defineProps<{
    form: ExpenseStatusFormData;
    errors: Partial<Record<keyof ExpenseStatusFormData, string>>;
}>();

const emit = defineEmits<{
    (e: 'update:form', value: ExpenseStatusFormData): void;
}>();

function update<K extends keyof ExpenseStatusFormData>(
    field: K,
    value: ExpenseStatusFormData[K],
): void {
    emit('update:form', { ...props.form, [field]: value });
}
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <Label for="background_colour"
                >Border colour <span class="text-destructive">*</span></Label
            >
            <Input
                id="background_colour"
                :model-value="form.background_colour"
                type="color"
                class="mt-1 block h-10 w-full p-1"
                @update:model-value="
                    update('background_colour', String($event))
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
                class="mt-1 block h-10 w-full p-1"
                @update:model-value="update('text_colour', String($event))"
            />
            <InputError :message="errors.text_colour" />
        </div>

        <div class="sm:col-span-2">
            <p class="mb-2 text-xs text-gray-400">Preview</p>
            <ExpenseStatusBadge
                :status="{
                    title: form.title || 'Expense status',
                    background_colour: form.background_colour,
                    text_colour: form.text_colour,
                }"
            />
        </div>
    </div>
</template>
