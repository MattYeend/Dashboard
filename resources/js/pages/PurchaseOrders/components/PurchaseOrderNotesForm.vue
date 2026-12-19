<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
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
            <Label for="notes">Internal notes</Label>
            <Textarea
                id="notes"
                :model-value="form.notes"
                rows="3"
                maxlength="2000"
                class="mt-1 block w-full"
                @update:model-value="update('notes', String($event))"
            />
            <InputError :message="errors.notes" />
        </div>

        <div>
            <Label for="terms">Terms</Label>
            <Textarea
                id="terms"
                :model-value="form.terms"
                rows="3"
                maxlength="2000"
                class="mt-1 block w-full"
                @update:model-value="update('terms', String($event))"
            />
            <InputError :message="errors.terms" />
        </div>
    </div>
</template>
