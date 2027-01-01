<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { ContractFormData } from '@/types/forms';

defineProps<{
    errors: Partial<Record<keyof ContractFormData, string>>;
}>();

const form = defineModel<ContractFormData>({ required: true });
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="grid gap-2">
            <Label for="start_date">Start date</Label>
            <Input
                id="start_date"
                v-model="form.start_date"
                type="date"
                required
            />
            <InputError :message="errors.start_date" />
        </div>

        <div class="grid gap-2">
            <Label for="end_date">End date</Label>
            <Input
                id="end_date"
                v-model="form.end_date"
                type="date"
                :min="form.start_date || undefined"
            />
            <p class="text-xs text-gray-400">
                Leave empty for an open-ended contract.
            </p>
            <InputError :message="errors.end_date" />
        </div>

        <div class="grid gap-2">
            <Label for="signed_at">Signed on</Label>
            <Input id="signed_at" v-model="form.signed_at" type="date" />
            <InputError :message="errors.signed_at" />
        </div>
    </div>
</template>
