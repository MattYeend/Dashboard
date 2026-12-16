<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Checkbox } from '@/components/ui/checkbox';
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
import type { SupplierFormData } from '@/types/forms';

const props = defineProps<{
    form: SupplierFormData;
    errors: Partial<Record<keyof SupplierFormData, string>>;
    accountManagerOptions: SelectOption[];
}>();

const emit = defineEmits<{
    (e: 'update:form', value: SupplierFormData): void;
}>();

function update<K extends keyof SupplierFormData>(
    field: K,
    value: SupplierFormData[K],
): void {
    emit('update:form', { ...props.form, [field]: value });
}
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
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
                placeholder="Enter supplier name"
                @update:model-value="update('name', String($event))"
            />
            <InputError :message="errors.name" />
        </div>

        <div>
            <Label for="email">Email</Label>
            <Input
                id="email"
                :model-value="form.email"
                type="email"
                maxlength="255"
                class="mt-1 block w-full"
                @update:model-value="update('email', String($event))"
            />
            <InputError :message="errors.email" />
        </div>

        <div>
            <Label for="phone">Phone</Label>
            <Input
                id="phone"
                :model-value="form.phone"
                type="text"
                maxlength="50"
                class="mt-1 block w-full"
                @update:model-value="update('phone', String($event))"
            />
            <InputError :message="errors.phone" />
        </div>

        <div>
            <Label for="website">Website</Label>
            <Input
                id="website"
                :model-value="form.website"
                type="url"
                maxlength="255"
                class="mt-1 block w-full"
                @update:model-value="update('website', String($event))"
            />
            <InputError :message="errors.website" />
        </div>

        <div>
            <Label for="account_manager_id">Account manager</Label>
            <Select
                :model-value="form.account_manager_id"
                @update:model-value="
                    update('account_manager_id', String($event))
                "
            >
                <SelectTrigger id="account_manager_id" class="mt-1 w-full">
                    <SelectValue placeholder="Select account manager" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="option in accountManagerOptions"
                        :key="option.value"
                        :value="String(option.value)"
                    >
                        {{ option.label }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <InputError :message="errors.account_manager_id" />
        </div>

        <div class="flex items-center space-x-2 sm:pt-6">
            <Checkbox
                id="is_active"
                :model-value="form.is_active"
                @update:model-value="update('is_active', $event === true)"
            />
            <Label for="is_active">Active</Label>
        </div>
        <InputError :message="errors.is_active" />

        <div class="sm:col-span-2">
            <Label for="notes">Notes</Label>
            <Textarea
                id="notes"
                :model-value="form.notes"
                rows="3"
                maxlength="2000"
                class="mt-1 block w-full"
                @update:model-value="update('notes', String($event))"
            />
            <InputError :message="errors.notes" />
        </div>
    </div>
</template>
