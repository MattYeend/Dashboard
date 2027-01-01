<script setup lang="ts">
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import ExpenseSelectField from '@/pages/Expenses/components/ExpenseSelectField.vue';
import type { ContractFormData, SelectOption } from '@/types/forms';

const props = defineProps<{
    errors: Partial<Record<keyof ContractFormData, string>>;
    ownerOptions: SelectOption[];
}>();

const form = defineModel<ContractFormData>({ required: true });

const owners = computed(() =>
    props.ownerOptions.map((owner) => ({
        value: String(owner.value),
        label: owner.label,
    })),
);
</script>

<template>
    <div class="grid gap-4">
        <div class="grid gap-2">
            <Label for="title">Title</Label>
            <Input id="title" v-model="form.title" maxlength="255" required />
            <InputError :message="errors.title" />
        </div>

        <div class="grid gap-2">
            <Label for="description">Description</Label>
            <Textarea
                id="description"
                v-model="form.description"
                rows="4"
                maxlength="10000"
            />
            <InputError :message="errors.description" />
        </div>

        <ExpenseSelectField
            id="owner_id"
            v-model="form.owner_id"
            label="Owner"
            placeholder="Select an owner"
            :options="owners"
            :error="errors.owner_id"
            required
        />
    </div>
</template>
