<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { PurchaseOrderFormData } from '@/types/forms';

const props = defineProps<{
    form: PurchaseOrderFormData;
    errors: Partial<Record<keyof PurchaseOrderFormData, string>>;
}>();

const emit = defineEmits<{
    (e: 'update:form', value: PurchaseOrderFormData): void;
}>();

function update<K extends keyof PurchaseOrderFormData>(
    field: K,
    value: PurchaseOrderFormData[K],
): void {
    emit('update:form', { ...props.form, [field]: value });
}
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <Label for="ordered_at">Order date</Label>
            <Input
                id="ordered_at"
                :model-value="form.ordered_at"
                type="date"
                class="mt-1 block w-full"
                @update:model-value="update('ordered_at', String($event))"
            />
            <InputError :message="errors.ordered_at" />
        </div>

        <div>
            <Label for="expected_at">Expected delivery</Label>
            <Input
                id="expected_at"
                :model-value="form.expected_at"
                type="date"
                class="mt-1 block w-full"
                @update:model-value="update('expected_at', String($event))"
            />
            <InputError :message="errors.expected_at" />
        </div>
    </div>
</template>
