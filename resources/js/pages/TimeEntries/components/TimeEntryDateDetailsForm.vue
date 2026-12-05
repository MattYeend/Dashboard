<script setup lang="ts">
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMinutes } from '@/lib/timesheets';
import type { TimeEntryFormData } from '@/types/forms';

const props = defineProps<{
    form: TimeEntryFormData;
    errors: Partial<Record<keyof TimeEntryFormData, string>>;
}>();

const emit = defineEmits<{
    (e: 'update:form', value: TimeEntryFormData): void;
}>();

const durationHint = computed(() => {
    const minutes = Number(props.form.duration_minutes);

    return Number.isInteger(minutes) && minutes > 0
        ? formatMinutes(minutes)
        : 'Between 1 and 1440 minutes.';
});

function update<K extends keyof TimeEntryFormData>(
    field: K,
    value: TimeEntryFormData[K],
): void {
    emit('update:form', { ...props.form, [field]: value });
}
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <Label for="entry_date"
                >Date <span class="text-destructive">*</span></Label
            >
            <Input
                id="entry_date"
                :model-value="form.entry_date"
                type="date"
                min="2000-01-01"
                max="2100-12-31"
                class="mt-1 block w-full"
                @update:model-value="update('entry_date', String($event))"
            />
            <InputError :message="errors.entry_date" />
        </div>

        <div>
            <Label for="duration_minutes"
                >Minutes <span class="text-destructive">*</span></Label
            >
            <Input
                id="duration_minutes"
                :model-value="form.duration_minutes"
                type="number"
                min="1"
                max="1440"
                step="1"
                class="mt-1 block w-full"
                @update:model-value="update('duration_minutes', String($event))"
            />
            <p class="mt-1 text-xs text-gray-400">{{ durationHint }}</p>
            <InputError :message="errors.duration_minutes" />
        </div>
    </div>
</template>
