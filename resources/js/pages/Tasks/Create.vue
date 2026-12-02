<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { nullIfBlank, numberOrNull } from '@/lib/forms';
import { store as tasksStore } from '@/routes/tasks';
import type {
    MilestoneOption,
    ProjectOption,
    TaskStatus,
    UserOption,
} from '@/types';
import TaskForm from './components/TaskForm.vue';

defineProps<{
    statuses: TaskStatus[];
    users: UserOption[];
    tags: { id: number; name: string }[];
    projectOptions: ProjectOption[];
    milestoneOptions: MilestoneOption[];
}>();

const form = useForm({
    title: '',
    description: null,
    due_date: null,
    assigned_date: null,
    assigned_to: null,
    status_id: null,
    project_id: null as number | null,
    milestone_id: null as number | null,
    tag_ids: [] as number[],
});

function submit(): void {
    form.transform((data) => ({
        ...data,
        description: nullIfBlank(data.description),
        due_date: nullIfBlank(data.due_date),
        assigned_date: nullIfBlank(data.assigned_date),
        assigned_to: numberOrNull(data.assigned_to),
        status_id: numberOrNull(data.status_id),
        project_id: numberOrNull(data.project_id),
        milestone_id: numberOrNull(data.milestone_id),
    })).post(tasksStore.url());
}
</script>

<template>
    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Create Task
            </h1>
            <TaskForm
                v-model:title="form.title"
                v-model:description="form.description"
                v-model:due-date="form.due_date"
                v-model:assigned-date="form.assigned_date"
                v-model:assigned-to="form.assigned_to"
                v-model:status-id="form.status_id"
                v-model:project-id="form.project_id"
                v-model:milestone-id="form.milestone_id"
                v-model:tag-ids="form.tag_ids"
                :is-editing="false"
                :processing="form.processing"
                :statuses="statuses"
                :users="users"
                :tags="tags"
                :project-options="projectOptions"
                :milestone-options="milestoneOptions"
                :errors="form.errors"
                @submit="submit"
            />
        </div>
    </div>
</template>
