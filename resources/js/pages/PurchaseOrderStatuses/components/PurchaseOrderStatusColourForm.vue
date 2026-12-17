<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <Label for="background_colour">Background colour</Label>
            <Input
                id="background_colour"
                :model-value="form.background_colour"
                type="color"
                class="mt-1 block w-full"
                @update:model-value="
                    update('background_colour', String($event))
                "
            />
            <InputError :message="errors.background_colour" />
        </div>

        <div>
            <Label for="text_colour">Text colour</Label>
            <Input
                id="text_colour"
                :model-value="form.text_colour"
                type="color"
                class="mt-1 block w-full"
                @update:model-value="update('text_colour', String($event))"
            />
            <InputError :message="errors.text_colour" />
        </div>
    </div>
</template>
