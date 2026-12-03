<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { TimesheetFormData } from '@/types/forms';

const props = defineProps<{
    form: TimesheetFormData;
    errors: Partial<Record<keyof TimesheetFormData, string>>;
}>();

const emit = defineEmits<{
    (e: 'update:form', value: TimesheetFormData): void;
}>();

function update<K extends keyof TimesheetFormData>(
    field: K,
    value: TimesheetFormData[K],
): void {
    emit('update:form', { ...props.form, [field]: value });
}
</script>

<template>
    <div class="space-y-4">
        <div>
            <Label for="week_start"
                >Week starting <span class="text-destructive">*</span></Label
            >
            <Input
                id="week_start"
                :model-value="form.week_start"
                type="date"
                class="mt-1 block w-full"
                @update:model-value="update('week_start', $event as string)"
            />
            <p class="mt-1 text-xs text-gray-400">
                Any date in the week. It is saved as the Monday of that week.
            </p>
            <InputError :message="errors.week_start" />
        </div>
    </div>
</template>
