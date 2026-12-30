<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { ContractStatusFormData } from '@/types/forms';

const props = defineProps<{
    form: ContractStatusFormData;
    errors: Partial<Record<keyof ContractStatusFormData, string>>;
    isSystem?: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:form', value: ContractStatusFormData): void;
}>();

function update<K extends keyof ContractStatusFormData>(
    field: K,
    value: ContractStatusFormData[K],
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
                :disabled="isSystem"
                class="mt-1 block w-full"
                placeholder="Enter contract status title"
                @update:model-value="update('title', String($event))"
            />
            <p v-if="isSystem" class="mt-1 text-xs text-gray-400">
                System statuses cannot be renamed.
            </p>
            <InputError :message="errors.title" />
        </div>

        <div class="sm:col-span-2">
            <Label for="description">Description</Label>
            <Textarea
                id="description"
                :model-value="form.description"
                rows="3"
                maxlength="5000"
                class="mt-1 block w-full"
                @update:model-value="update('description', String($event))"
            />
            <InputError :message="errors.description" />
        </div>
    </div>
</template>
