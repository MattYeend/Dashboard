<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { ExpenseStatusFormData } from '@/types/forms';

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
        <div class="sm:col-span-2">
            <Label for="title"
                >Title <span class="text-destructive">*</span></Label
            >
            <Input
                id="title"
                :model-value="form.title"
                type="text"
                maxlength="255"
                class="mt-1 block w-full"
                placeholder="Enter expense status title"
                @update:model-value="update('title', String($event))"
            />
            <InputError :message="errors.title" />
        </div>

        <div class="sm:col-span-2">
            <Label for="description">Description</Label>
            <Textarea
                id="description"
                :model-value="form.description"
                rows="3"
                maxlength="2000"
                class="mt-1 block w-full"
                @update:model-value="update('description', String($event))"
            />
            <InputError :message="errors.description" />
        </div>
    </div>
</template>
