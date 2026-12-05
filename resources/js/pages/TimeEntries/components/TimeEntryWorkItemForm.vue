<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTimeableOptions } from '@/composables/useTimeableOptions';
import type { TimeEntryWorkItem, TimeEntryWorkItemType } from '@/types';
import type { TimeEntryFormData } from '@/types/forms';

const props = defineProps<{
    form: TimeEntryFormData;
    errors: Partial<Record<keyof TimeEntryFormData, string>>;
    workItemTypes: TimeEntryWorkItemType[];
    currentWorkItem?: TimeEntryWorkItem | null;
}>();

const emit = defineEmits<{
    (e: 'update:form', value: TimeEntryFormData): void;
}>();

const { options, search, loading, error, load, onSearch, reset } =
    useTimeableOptions(() => props.form.timeable_type);

// Remembered so the chosen item stays listed when a search no longer matches it.
const selected = ref<TimeEntryWorkItem | null>(props.currentWorkItem ?? null);

const items = computed<TimeEntryWorkItem[]>(() => {
    const current = selected.value;

    if (!current || options.value.some((item) => item.id === current.id)) {
        return options.value;
    }

    return [current, ...options.value];
});

watch(() => props.form.timeable_type, load, { immediate: true });

function onTypeChange(type: string): void {
    if (type === props.form.timeable_type) {
        return;
    }

    selected.value = null;
    reset();
    emit('update:form', {
        ...props.form,
        timeable_type: type,
        timeable_id: '',
    });
}

function onItemChange(id: string): void {
    selected.value = items.value.find((item) => String(item.id) === id) ?? null;
    emit('update:form', { ...props.form, timeable_id: id });
}
</script>

<template>
    <div class="space-y-4">
        <div>
            <Label for="timeable_type"
                >Work item type <span class="text-destructive">*</span></Label
            >
            <Select
                :model-value="form.timeable_type"
                @update:model-value="onTypeChange(String($event))"
            >
                <SelectTrigger id="timeable_type" class="mt-1 w-full">
                    <SelectValue placeholder="Select type" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="type in workItemTypes"
                        :key="type.key"
                        :value="type.key"
                    >
                        {{ type.label }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <InputError :message="errors.timeable_type" />
        </div>

        <div>
            <Label for="timeable_search">Search work items</Label>
            <Input
                id="timeable_search"
                :model-value="search"
                type="search"
                maxlength="100"
                class="mt-1 block w-full"
                :disabled="!form.timeable_type"
                @update:model-value="onSearch(String($event))"
            />
        </div>

        <div>
            <Label for="timeable_id"
                >Work item <span class="text-destructive">*</span></Label
            >
            <Select
                :model-value="form.timeable_id"
                :disabled="!form.timeable_type"
                @update:model-value="onItemChange(String($event))"
            >
                <SelectTrigger id="timeable_id" class="mt-1 w-full">
                    <SelectValue
                        :placeholder="
                            loading ? 'Loading…' : 'Select work item'
                        "
                    />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="item in items"
                        :key="item.id"
                        :value="String(item.id)"
                    >
                        {{ item.label ?? `#${item.id}` }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <p v-if="error" class="mt-1 text-sm text-destructive">
                {{ error }}
            </p>
            <InputError :message="errors.timeable_id" />
        </div>
    </div>
</template>