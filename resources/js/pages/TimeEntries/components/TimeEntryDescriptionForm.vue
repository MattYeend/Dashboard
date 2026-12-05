<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { TimeEntryFormData } from '@/types/forms';

const props = defineProps<{
    form: TimeEntryFormData;
    errors: Partial<Record<keyof TimeEntryFormData, string>>;
}>();

const emit = defineEmits<{
    (e: 'update:form', value: TimeEntryFormData): void;
}>();

function update<K extends keyof TimeEntryFormData>(
    field: K,
    value: TimeEntryFormData[K],
): void {
    emit('update:form', { ...props.form, [field]: value });
}
</script>

<template>
    <div class="space-y-4">
        <div>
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

        <div class="flex items-center space-x-2">
            <Checkbox
                id="is_billable"
                :model-value="form.is_billable"
                @update:model-value="update('is_billable', $event === true)"
            />
            <Label for="is_billable">Billable</Label>
        </div>
        <InputError :message="errors.is_billable" />
    </div>
</template>
