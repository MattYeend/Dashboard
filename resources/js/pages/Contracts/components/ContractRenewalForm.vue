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
            <Label for="renewal_date">Renewal date</Label>
            <Input
                id="renewal_date"
                v-model="form.renewal_date"
                type="date"
                :min="form.start_date || undefined"
            />
            <InputError :message="errors.renewal_date" />
        </div>

        <div class="grid gap-2">
            <Label for="notice_period_days">Notice period (days)</Label>
            <Input
                id="notice_period_days"
                v-model="form.notice_period_days"
                type="number"
                min="0"
                max="3650"
            />
            <InputError :message="errors.notice_period_days" />
        </div>

        <div class="grid gap-2">
            <Label for="renewal_term_months">Renewal term (months)</Label>
            <Input
                id="renewal_term_months"
                v-model="form.renewal_term_months"
                type="number"
                min="1"
                max="600"
            />
            <InputError :message="errors.renewal_term_months" />
        </div>

        <div class="grid content-start gap-2">
            <div class="flex items-center gap-2">
                <input
                    id="auto_renews"
                    v-model="form.auto_renews"
                    type="checkbox"
                    class="h-4 w-4"
                />
                <Label for="auto_renews">Renews automatically</Label>
            </div>
            <InputError :message="errors.auto_renews" />
        </div>
    </div>
</template>
