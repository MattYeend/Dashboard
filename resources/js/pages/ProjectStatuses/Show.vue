<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import {
    destroy as projectStatusesDestroy,
    edit as projectStatusesEdit,
    index as projectStatusesIndex,
} from '@/routes/project-statuses';
import type { PermissionsMeta, ProjectStatus } from '@/types';
import ProjectStatusAuditDetails from './components/ProjectStatusAuditDetails.vue';
import ProjectStatusBasicDetails from './components/ProjectStatusBasicDetails.vue';
import ProjectStatusColoursDetails from './components/ProjectStatusColoursDetails.vue';

interface Props {
    projectStatus: ProjectStatus;
    permissions_meta: PermissionsMeta;
    canEdit?: boolean;
}

const props = defineProps<Props>();

const deleteDialogOpen = ref(false);
const deleteProcessing = ref(false);

function requestDestroy(): void {
    if (!props.projectStatus?.id) {
        return;
    }

    deleteDialogOpen.value = true;
}

function destroy(): void {
    if (!props.projectStatus?.id) {
        return;
    }

    deleteProcessing.value = true;

    router.delete(projectStatusesDestroy.url(props.projectStatus.id), {
        onFinish: () => {
            deleteProcessing.value = false;
            deleteDialogOpen.value = false;
        },
    });
}
</script>

<template>
    <div class="py-6">
        <div class="mx-auto px-4 sm:px-6 lg:px-8">
            <div
                class="mb-6 flex flex-wrap items-center justify-between gap-4 border-b pb-4"
            >
                <h1 class="text-2xl font-semibold text-gray-300">
                    {{ projectStatus.title }}
                </h1>
                <div class="ml-auto flex flex-wrap gap-2">
                    <Button as-child variant="outline">
                        <Link :href="projectStatusesIndex.url()">Back</Link>
                    </Button>
                    <Button v-if="canEdit" as-child>
                        <Link
                            :href="projectStatusesEdit.url(projectStatus.id)"
                            >Edit</Link
                        >
                    </Button>
                    <button
                        v-if="permissions_meta.can_delete !== false"
                        type="button"
                        class="inline-flex items-center rounded-md px-4 py-2 text-sm font-medium text-red-600"
                        @click="requestDestroy"
                    >
                        Delete
                    </button>
                </div>
            </div>

            <div class="space-y-6">
                <ProjectStatusBasicDetails :project-status="projectStatus" />
                <ProjectStatusColoursDetails :project-status="projectStatus" />
                <ProjectStatusAuditDetails :project-status="projectStatus" />
            </div>
        </div>

        <ConfirmDialog
            v-model:open="deleteDialogOpen"
            title="Delete project status"
            description="This project status will be moved to trash."
            confirm-label="Delete"
            :processing="deleteProcessing"
            @confirm="destroy"
        />
    </div>
</template>