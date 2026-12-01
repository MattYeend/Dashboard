<script setup lang="ts">
import type { InertiaFormProps } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { ProjectFormData } from '@/types/forms';

interface Props {
    errors: Partial<InertiaFormProps<ProjectFormData>['errors']>;
}

defineProps<Props>();

const budgetHours = defineModel<string | null>('budgetHours', {
    default: null,
});
</script>

<template>
    <div class="space-y-4">
        <div>
            <Label for="budget_hours">Budget (hours)</Label>
            <Input
                id="budget_hours"
                :model-value="budgetHours ?? ''"
                type="number"
                step="0.01"
                min="0"
                class="mt-1 block w-full"
                @update:model-value="budgetHours = ($event as string) || null"
            />
            <InputError :message="errors.budget_hours" />
        </div>
    </div>
</template>
