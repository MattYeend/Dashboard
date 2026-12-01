<script setup lang="ts">
import type { InertiaFormProps } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { MilestoneFormData } from '@/types/forms';

interface Props {
    minDate: string | null;
    maxDate: string | null;
    errors: Partial<InertiaFormProps<MilestoneFormData>['errors']>;
}

defineProps<Props>();

const dueDate = defineModel<string | null>('dueDate', { default: null });
</script>

<template>
    <div class="space-y-4">
        <div>
            <Label for="due_date"
                >Due Date <span class="text-destructive">*</span></Label
            >
            <Input
                id="due_date"
                :model-value="dueDate ?? ''"
                type="date"
                :min="minDate ?? undefined"
                :max="maxDate ?? undefined"
                class="mt-1 block w-full"
                @update:model-value="dueDate = ($event as string) || null"
            />
            <InputError :message="errors.due_date" />
        </div>
    </div>
</template>
