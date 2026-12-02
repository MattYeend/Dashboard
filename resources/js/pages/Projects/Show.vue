<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import ProjectAuditDetails from '@/pages/Projects/components/ProjectAuditDetails.vue';
import ProjectBasicDetails from '@/pages/Projects/components/ProjectBasicDetails.vue';
import ProjectBudgetDetails from '@/pages/Projects/components/ProjectBudgetDetails.vue';
import ProjectDateDetails from '@/pages/Projects/components/ProjectDateDetails.vue';
import ProjectMilestones from '@/pages/Projects/components/ProjectMilestones.vue';
import ProjectProgress from '@/pages/Projects/components/ProjectProgress.vue';
import ProjectTasks from '@/pages/Projects/components/ProjectTasks.vue';
import {
    edit as projectsEdit,
    destroy as projectsDestroy,
    index as projectsIndex,
} from '@/routes/projects';
import { index as milestonesIndex } from '@/routes/projects/milestones';
import type {
    PermissionsMeta,
    Project,
    ProjectMilestone,
    Task,
} from '@/types';

interface ProjectProgressData {
    total: number;
    completed: number;
    percentage: number;
    overdue_milestones: number;
}

interface Props {
    project: Project & { milestones?: ProjectMilestone[] };
    permissions_meta: PermissionsMeta;
    progress: ProjectProgressData;
    tasks: Task[];
}

const props = defineProps<Props>();

const deleteDialogOpen = ref(false);
const deleteProcessing = ref(false);

function requestDestroy(): void {
    if (!props.project?.id) {
        return;
    }

    deleteDialogOpen.value = true;
}

function destroy(): void {
    if (!props.project?.id) {
        return;
    }

    deleteProcessing.value = true;

    router.delete(projectsDestroy.url(props.project.id), {
        onFinish: () => {
            deleteProcessing.value = false;
            deleteDialogOpen.value = false;
        },
    });
}
</script>

<template>
    <Head :title="project.code" />

    <div class="py-6">
        <div class="mx-auto px-4 sm:px-6 lg:px-8">
            <div
                class="mb-6 flex flex-wrap items-center justify-between gap-4 border-b pb-4"
            >
                <h1 class="text-2xl font-semibold text-gray-300">
                    {{ project.code }}
                </h1>
                <div class="ml-auto flex flex-wrap gap-2">
                    <Button as-child variant="outline">
                        <Link :href="projectsIndex.url()">Back</Link>
                    </Button>
                    <Button as-child variant="outline">
                        <Link
                            :href="milestonesIndex.url({ project: project.id })"
                            >Milestones</Link
                        >
                    </Button>
                    <Button v-if="permissions_meta.can_update" as-child>
                        <Link :href="projectsEdit.url(project.id)">Edit</Link>
                    </Button>
                    <button
                        v-if="permissions_meta.can_delete"
                        type="button"
                        class="inline-flex items-center rounded-md px-4 py-2 text-sm font-medium text-red-600"
                        @click="requestDestroy"
                    >
                        Delete
                    </button>
                </div>
            </div>

            <div class="space-y-6">
                <ProjectBasicDetails :project="project" />
                <ProjectProgress :progress="progress" />
                <ProjectMilestones
                    :project-id="project.id"
                    :milestones="project.milestones ?? []"
                    :can-complete="permissions_meta.can_update ?? false"
                />
                <ProjectTasks :tasks="tasks" />
                <ProjectDateDetails :project="project" />
                <ProjectBudgetDetails :project="project" />
                <ProjectAuditDetails :project="project" />
            </div>
        </div>

        <ConfirmDialog
            v-model:open="deleteDialogOpen"
            title="Delete project"
            description="This project will be moved to trash."
            confirm-label="Delete"
            :processing="deleteProcessing"
            @confirm="destroy"
        />
    </div>
</template>