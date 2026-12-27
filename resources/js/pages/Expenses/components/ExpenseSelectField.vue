<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { SelectOption } from '@/types';

/** Reka UI does not allow an empty item value, so "none" stands in for it. */
const NONE = 'none';

defineProps<{
    id: string;
    label: string;
    modelValue: string;
    options: SelectOption[];
    placeholder: string;
    noneLabel?: string;
    required?: boolean;
    error?: string;
}>();

const emit = defineEmits<{
    (e: 'update:modelValue', value: string): void;
}>();

function onSelect(value: unknown): void {
    emit('update:modelValue', value === NONE ? '' : String(value));
}
</script>

<template>
    <div>
        <Label :for="id"
            >{{ label }}
            <span v-if="required" class="text-destructive">*</span></Label
        >
        <Select :model-value="modelValue" @update:model-value="onSelect">
            <SelectTrigger :id="id" class="mt-1 w-full">
                <SelectValue :placeholder="placeholder" />
            </SelectTrigger>
            <SelectContent>
                <SelectItem v-if="noneLabel" :value="NONE">
                    {{ noneLabel }}
                </SelectItem>
                <SelectItem
                    v-for="option in options"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </SelectItem>
            </SelectContent>
        </Select>
        <InputError :message="error" />
    </div>
</template>
