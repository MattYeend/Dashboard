<script setup lang="ts">
import type { InertiaFormProps } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import ProjectBasicDetailsForm from '@/pages/Projects/components/ProjectBasicDetailsForm.vue';
import ProjectBudgetDetailsForm from '@/pages/Projects/components/ProjectBudgetDetailsForm.vue';
import ProjectDateDetailsForm from '@/pages/Projects/components/ProjectDateDetailsForm.vue';
import { index as projectsIndex } from '@/routes/projects';
import type { UserOption } from '@/types';
import type { ProjectFormData } from '@/types/forms';

interface Props {
    isEditing: boolean;
    processing: boolean;
    users: UserOption[];
    companies: UserOption[];
    errors: Partial<InertiaFormProps<ProjectFormData>['errors']>;
}

defineProps<Props>();
defineEmits<{ submit: [] }>();

const name = defineModel<string>('name', { required: true });
const description = defineModel<string | null>('description', {
    default: null,
});
const ownerId = defineModel<number | null>('ownerId', { default: null });
const companyId = defineModel<number | null>('companyId', { default: null });
const startDate = defineModel<string | null>('startDate', { default: null });
const dueDate = defineModel<string | null>('dueDate', { default: null });
const budgetHours = defineModel<string | null>('budgetHours', {
    default: null,
});
</script>

<template>
    <form class="space-y-6" @submit.prevent="$emit('submit')">
        <ProjectBasicDetailsForm
            v-model:name="name"
            v-model:description="description"
            v-model:owner-id="ownerId"
            v-model:company-id="companyId"
            :users="users"
            :companies="companies"
            :errors="errors"
        />
        <ProjectDateDetailsForm
            v-model:start-date="startDate"
            v-model:due-date="dueDate"
            :errors="errors"
        />
        <ProjectBudgetDetailsForm
            v-model:budget-hours="budgetHours"
            :errors="errors"
        />

        <div class="flex items-center justify-end space-x-3">
            <Button as-child variant="outline">
                <Link :href="projectsIndex.url()">Cancel</Link>
            </Button>
            <Button type="submit" :disabled="processing">
                {{ isEditing ? 'Update Project' : 'Create Project' }}
            </Button>
        </div>
    </form>
</template>
