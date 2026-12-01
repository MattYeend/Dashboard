<script setup lang="ts">
import type { InertiaFormProps } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import MilestoneBasicDetailsForm from '@/pages/Milestones/components/MilestoneBasicDetailsForm.vue';
import MilestoneDateDetailsForm from '@/pages/Milestones/components/MilestoneDateDetailsForm.vue';
import { index as milestonesIndex } from '@/routes/projects/milestones';
import type { Project } from '@/types';
import type { MilestoneFormData } from '@/types/forms';

interface Props {
    project: Project;
    isEditing: boolean;
    processing: boolean;
    errors: Partial<InertiaFormProps<MilestoneFormData>['errors']>;
}

defineProps<Props>();
defineEmits<{ submit: [] }>();

const title = defineModel<string>('title', { required: true });
const description = defineModel<string | null>('description', {
    default: null,
});
const position = defineModel<number | null>('position', { default: null });
const dueDate = defineModel<string | null>('dueDate', { default: null });
</script>

<template>
    <form class="space-y-6" @submit.prevent="$emit('submit')">
        <MilestoneBasicDetailsForm
            v-model:title="title"
            v-model:description="description"
            v-model:position="position"
            :errors="errors"
        />
        <MilestoneDateDetailsForm
            v-model:due-date="dueDate"
            :min-date="project.start_date"
            :max-date="project.due_date"
            :errors="errors"
        />

        <div class="flex items-center justify-end space-x-3">
            <Button as-child variant="outline">
                <Link :href="milestonesIndex.url({ project: project.id })">
                    Cancel
                </Link>
            </Button>
            <Button type="submit" :disabled="processing">
                {{ isEditing ? 'Update Milestone' : 'Create Milestone' }}
            </Button>
        </div>
    </form>
</template>
