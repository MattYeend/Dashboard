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

const startDate = defineModel<string | null>('startDate', { default: null });
const dueDate = defineModel<string | null>('dueDate', { default: null });
</script>

<template>
    <div class="space-y-4">
        <div>
            <Label for="start_date">Start Date</Label>
            <Input
                id="start_date"
                :model-value="startDate ?? ''"
                type="date"
                class="mt-1 block w-full"
                @update:model-value="startDate = ($event as string) || null"
            />
            <InputError :message="errors.start_date" />
        </div>

        <div>
            <Label for="due_date">Due Date</Label>
            <Input
                id="due_date"
                :model-value="dueDate ?? ''"
                type="date"
                :min="startDate ?? undefined"
                class="mt-1 block w-full"
                @update:model-value="dueDate = ($event as string) || null"
            />
            <InputError :message="errors.due_date" />
        </div>
    </div>
</template>
