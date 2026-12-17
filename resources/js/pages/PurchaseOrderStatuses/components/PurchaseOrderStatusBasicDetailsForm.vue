<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { PurchaseOrderStatusFormData } from '@/types/forms';

const props = defineProps<{
    form: PurchaseOrderStatusFormData;
    errors: Partial<Record<keyof PurchaseOrderStatusFormData, string>>;
}>();

const emit = defineEmits<{
    (e: 'update:form', value: PurchaseOrderStatusFormData): void;
}>();

function update<K extends keyof PurchaseOrderStatusFormData>(
    field: K,
    value: PurchaseOrderStatusFormData[K],
): void {
    emit('update:form', { ...props.form, [field]: value });
}
</script>

<template>
    <div class="space-y-4">
        <div>
            <Label for="title"
                >Title <span class="text-destructive">*</span></Label
            >
            <Input
                id="title"
                :model-value="form.title"
                type="text"
                maxlength="255"
                class="mt-1 block w-full"
                placeholder="Enter status title"
                @update:model-value="update('title', String($event))"
            />
            <InputError :message="errors.title" />
        </div>

        <div>
            <Label for="description">Description</Label>
            <Textarea
                id="description"
                :model-value="form.description"
                rows="3"
                maxlength="2000"
                class="mt-1 block w-full"
                placeholder="Enter status description"
                @update:model-value="update('description', String($event))"
            />
            <InputError :message="errors.description" />
        </div>
    </div>
</template>
