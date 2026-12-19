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
import type { PurchaseOrderFormData } from '@/types/forms';

const props = defineProps<{
    form: PurchaseOrderFormData;
    errors: Partial<Record<keyof PurchaseOrderFormData, string>>;
    supplierOptions: SelectOption[];
    buyerOptions: SelectOption[];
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
            <Label for="supplier_id"
                >Supplier <span class="text-destructive">*</span></Label
            >
            <Select
                :model-value="form.supplier_id"
                @update:model-value="update('supplier_id', String($event))"
            >
                <SelectTrigger id="supplier_id" class="mt-1 w-full">
                    <SelectValue placeholder="Select supplier" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="option in supplierOptions"
                        :key="option.value"
                        :value="String(option.value)"
                    >
                        {{ option.label }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <InputError :message="errors.supplier_id" />
        </div>

        <div>
            <Label for="title"
                >Reference <span class="text-destructive">*</span></Label
            >
            <Input
                id="title"
                :model-value="form.title"
                type="text"
                maxlength="255"
                class="mt-1 block w-full"
                placeholder="Enter purchase order reference"
                @update:model-value="update('title', String($event))"
            />
            <InputError :message="errors.title" />
        </div>

        <div>
            <Label for="buyer_id">Buyer</Label>
            <Select
                :model-value="form.buyer_id"
                @update:model-value="update('buyer_id', String($event))"
            >
                <SelectTrigger id="buyer_id" class="mt-1 w-full">
                    <SelectValue placeholder="Select buyer" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="option in buyerOptions"
                        :key="option.value"
                        :value="String(option.value)"
                    >
                        {{ option.label }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <InputError :message="errors.buyer_id" />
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
