<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import MilestoneAuditDetails from '@/pages/Milestones/components/MilestoneAuditDetails.vue';
import MilestoneBasicDetails from '@/pages/Milestones/components/MilestoneBasicDetails.vue';
import MilestoneDateDetails from '@/pages/Milestones/components/MilestoneDateDetails.vue';
import {
    edit as milestonesEdit,
    destroy as milestonesDestroy,
    index as milestonesIndex,
} from '@/routes/projects/milestones';
import type { Milestone, PermissionsMeta, Project } from '@/types';

interface Props {
    project: Project;
    milestone: Milestone;
    permissions_meta: PermissionsMeta;
}

const props = defineProps<Props>();

const deleteDialogOpen = ref(false);
const deleteProcessing = ref(false);

function requestDestroy(): void {
    if (!props.milestone?.id) {
        return;
    }

    deleteDialogOpen.value = true;
}

function destroy(): void {
    if (!props.milestone?.id) {
        return;
    }

    deleteProcessing.value = true;

    router.delete(
        milestonesDestroy.url({
            project: props.project.id,
            milestone: props.milestone.id,
        }),
        {
            onFinish: () => {
                deleteProcessing.value = false;
                deleteDialogOpen.value = false;
            },
        },
    );
}
</script>

<template>
    <Head :title="milestone.title" />

    <div class="py-6">
        <div class="mx-auto px-4 sm:px-6 lg:px-8">
            <div
                class="mb-6 flex flex-wrap items-center justify-between gap-4 border-b pb-4"
            >
                <h1 class="text-2xl font-semibold text-gray-300">
                    {{ milestone.title }}
                </h1>
                <div class="ml-auto flex flex-wrap gap-2">
                    <Button as-child variant="outline">
                        <Link
                            :href="milestonesIndex.url({ project: project.id })"
                            >Back</Link
                        >
                    </Button>
                    <Button v-if="permissions_meta.can_update" as-child>
                        <Link
                            :href="
                                milestonesEdit.url({
                                    project: project.id,
                                    milestone: milestone.id,
                                })
                            "
                            >Edit</Link
                        >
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
                <MilestoneBasicDetails :milestone="milestone" />
                <MilestoneDateDetails :milestone="milestone" />
                <MilestoneAuditDetails :milestone="milestone" />
            </div>
        </div>

        <ConfirmDialog
            v-model:open="deleteDialogOpen"
            title="Delete milestone"
            description="This milestone will be moved to trash."
            confirm-label="Delete"
            :processing="deleteProcessing"
            @confirm="destroy"
        />
    </div>
</template>
