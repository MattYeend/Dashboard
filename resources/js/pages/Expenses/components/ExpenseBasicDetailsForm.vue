<script setup lang="ts">
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { ExpenseFormData } from '@/types/forms';
import ExpenseSelectField from './ExpenseSelectField.vue';

const props = defineProps<{
    form: ExpenseFormData;
    errors: Partial<Record<keyof ExpenseFormData, string>>;
    categories: Record<string, string>;
}>();

const emit = defineEmits<{
    (e: 'update:form', value: ExpenseFormData): void;
}>();

function update<K extends keyof ExpenseFormData>(
    field: K,
    value: ExpenseFormData[K],
): void {
    emit('update:form', { ...props.form, [field]: value });
}

const categoryOptions = computed(() =>
    Object.entries(props.categories).map(([value, label]) => ({
        value,
        label,
    })),
);

const now = new Date();
const today = [
    now.getFullYear(),
    String(now.getMonth() + 1).padStart(2, '0'),
    String(now.getDate()).padStart(2, '0'),
].join('-');
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <Label for="description"
                >Description <span class="text-destructive">*</span></Label
            >
            <Input
                id="description"
                :model-value="form.description"
                type="text"
                maxlength="255"
                class="mt-1 block w-full"
                @update:model-value="update('description', String($event))"
            />
            <InputError :message="errors.description" />
        </div>

        <ExpenseSelectField
            id="category"
            label="Category"
            placeholder="Select category"
            required
            :model-value="form.category"
            :options="categoryOptions"
            :error="errors.category"
            @update:model-value="update('category', $event)"
        />

        <div>
            <Label for="incurred_on"
                >Date incurred <span class="text-destructive">*</span></Label
            >
            <Input
                id="incurred_on"
                :model-value="form.incurred_on"
                type="date"
                :max="today"
                class="mt-1 block w-full"
                @update:model-value="update('incurred_on', String($event))"
            />
            <InputError :message="errors.incurred_on" />
        </div>
    </div>
</template>
