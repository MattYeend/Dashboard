<script setup lang="ts">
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
import { Textarea } from '@/components/ui/textarea';
import type { SelectOption } from '@/types';
import type { PurchaseOrderItemFormData } from '@/types/forms';

const props = defineProps<{
    form: PurchaseOrderItemFormData;
    errors: Partial<Record<keyof PurchaseOrderItemFormData, string>>;
    productOptions: SelectOption[];
}>();

const emit = defineEmits<{
    (e: 'update:form', value: PurchaseOrderItemFormData): void;
}>();

function update<K extends keyof PurchaseOrderItemFormData>(
    field: K,
    value: PurchaseOrderItemFormData[K],
): void {
    emit('update:form', { ...props.form, [field]: value });
}
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <Label for="product_id">Product</Label>
            <Select
                :model-value="form.product_id"
                @update:model-value="update('product_id', String($event))"
            >
                <SelectTrigger id="product_id" class="mt-1 w-full">
                    <SelectValue placeholder="Select product" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="option in productOptions"
                        :key="option.value"
                        :value="String(option.value)"
                    >
                        {{ option.label }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <p class="mt-1 text-xs text-gray-400">
                Selecting a product copies its name and price when you save.
            </p>
            <InputError :message="errors.product_id" />
        </div>

        <div>
            <Label for="position">Position</Label>
            <Input
                id="position"
                :model-value="form.position"
                type="number"
                min="0"
                step="1"
                class="mt-1 block w-full"
                @update:model-value="update('position', String($event))"
            />
            <InputError :message="errors.position" />
        </div>

        <div>
            <Label for="name"
                >Name <span class="text-destructive">*</span></Label
            >
            <Input
                id="name"
                :model-value="form.name"
                type="text"
                maxlength="255"
                class="mt-1 block w-full"
                placeholder="Enter line name"
                @update:model-value="update('name', String($event))"
            />
            <InputError :message="errors.name" />
        </div>

        <div>
            <Label for="unit">Unit</Label>
            <Input
                id="unit"
                :model-value="form.unit"
                type="text"
                maxlength="50"
                class="mt-1 block w-full"
                placeholder="each"
                @update:model-value="update('unit', String($event))"
            />
            <InputError :message="errors.unit" />
        </div>

        <div class="sm:col-span-2">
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
    </div>
</template>
