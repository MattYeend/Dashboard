<script setup lang="ts">
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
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
import type { TimeEntryWorkItemKey, TimeEntryWorkItemType } from '@/types';

defineProps<{
    workItemTypes: TimeEntryWorkItemType[];
}>();

const emit = defineEmits<{
    add: [type: TimeEntryWorkItemKey, id: number, label: string];
}>();

const type = ref<TimeEntryWorkItemKey | ''>('');
const itemId = ref('');

const { options, search, loading, error, load, onSearch, reset } =
    useTimeableOptions(() => type.value);

watch(type, () => {
    itemId.value = '';
    reset();
    load();
});

function addRow(): void {
    const item = options.value.find(
        (option) => String(option.id) === itemId.value,
    );

    if (!type.value || !item) {
        return;
    }

    emit('add', type.value, item.id, item.label ?? `#${item.id}`);
    itemId.value = '';
}
</script>

<template>
    <div class="grid grid-cols-1 items-end gap-4 sm:grid-cols-4">
        <div>
            <Label for="add_row_type">Work item type</Label>
            <Select v-model="type">
                <SelectTrigger id="add_row_type" class="mt-1 w-full">
                    <SelectValue placeholder="Select type" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="option in workItemTypes"
                        :key="option.key"
                        :value="option.key"
                    >
                        {{ option.label }}
                    </SelectItem>
                </SelectContent>
            </Select>
        </div>

        <div>
            <Label for="add_row_search">Search work items</Label>
            <Input
                id="add_row_search"
                :model-value="search"
                type="search"
                maxlength="100"
                class="mt-1"
                :disabled="!type"
                @update:model-value="onSearch(String($event))"
            />
        </div>

        <div>
            <Label for="add_row_item">Work item</Label>
            <Select v-model="itemId" :disabled="!type">
                <SelectTrigger id="add_row_item" class="mt-1 w-full">
                    <SelectValue
                        :placeholder="loading ? 'Loading…' : 'Select work item'"
                    />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="item in options"
                        :key="item.id"
                        :value="String(item.id)"
                    >
                        {{ item.label ?? `#${item.id}` }}
                    </SelectItem>
                </SelectContent>
            </Select>
        </div>

        <Button
            type="button"
            variant="outline"
            :disabled="!itemId"
            @click="addRow"
        >
            Add row
        </Button>

        <p v-if="error" class="text-sm text-destructive sm:col-span-4">
            {{ error }}
        </p>
    </div>
</template>
