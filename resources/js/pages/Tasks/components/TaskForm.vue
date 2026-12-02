<script setup lang="ts">
import type { InertiaFormProps } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import TaskAssignmentDetailsForm from '@/pages/Tasks/components/TaskAssignmentDetailsForm.vue';
import TaskBasicDetailsForm from '@/pages/Tasks/components/TaskBasicDetailsForm.vue';
import TaskDateDetailsForm from '@/pages/Tasks/components/TaskDateDetailsForm.vue';
import TaskProjectDetailsForm from '@/pages/Tasks/components/TaskProjectDetailsForm.vue';
import TaskTagsForm from '@/pages/Tasks/components/TaskTagsForm.vue';
import { index as tasksIndex } from '@/routes/tasks';
import type {
    MilestoneOption,
    ProjectOption,
    TaskStatus,
    UserOption,
} from '@/types';
import type { TaskFormData } from '@/types/forms';

interface Props {
    isEditing: boolean;
    processing: boolean;
    statuses: TaskStatus[];
    users: UserOption[];
    errors: Partial<InertiaFormProps<TaskFormData>['errors']>;
    tags: { id: number; name: string }[];
    projectOptions: ProjectOption[];
    milestoneOptions: MilestoneOption[];
}

defineProps<Props>();
defineEmits<{ submit: [] }>();

const title = defineModel<string>('title', { required: true });
const description = defineModel<string | null>('description', {
    default: null,
});
const dueDate = defineModel<string | null>('dueDate', { default: null });
const assignedDate = defineModel<string | null>('assignedDate', {
    default: null,
});
const assignedTo = defineModel<number | null>('assignedTo', { default: null });
const statusId = defineModel<number | null>('statusId', { default: null });
const projectId = defineModel<number | null>('projectId', { default: null });
const milestoneId = defineModel<number | null>('milestoneId', {
    default: null,
});
const tagIds = defineModel<number[]>('tagIds', { default: () => [] });
</script>

<template>
    <form class="space-y-6" @submit.prevent="$emit('submit')">
        <TaskBasicDetailsForm
            v-model:title="title"
            v-model:description="description"
            v-model:status-id="statusId"
            :statuses="statuses"
            :errors="errors"
        />
        <TaskProjectDetailsForm
            v-model:project-id="projectId"
            v-model:milestone-id="milestoneId"
            :project-options="projectOptions"
            :milestone-options="milestoneOptions"
            :errors="errors"
        />
        <TaskAssignmentDetailsForm
            v-model:assigned-to="assignedTo"
            :users="users"
            :errors="errors"
        />
        <TaskDateDetailsForm
            v-model:due-date="dueDate"
            v-model:assigned-date="assignedDate"
            :errors="errors"
        />
        <TaskTagsForm v-model:tag-ids="tagIds" :tags="tags" :errors="errors" />

        <div class="flex items-center justify-end space-x-3">
            <Button as-child variant="outline">
                <Link :href="tasksIndex.url()">Cancel</Link>
            </Button>
            <Button type="submit" :disabled="processing">
                {{ isEditing ? 'Update Task' : 'Create Task' }}
            </Button>
        </div>
    </form>
</template>
