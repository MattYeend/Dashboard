<script setup lang="ts">
import ProjectStatusBadge from '@/pages/Projects/components/ProjectStatusBadge.vue';
import type { Project } from '@/types';

interface Props {
    project: Project;
}

defineProps<Props>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Basic details</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-400">Project code</dt>
                <dd class="text-sm">{{ project.code }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Name</dt>
                <dd class="text-sm">{{ project.name }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Description</dt>
                <dd class="text-sm whitespace-pre-line">
                    {{ project.description ?? '-' }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Owner</dt>
                <dd class="text-sm">{{ project.owner?.name ?? '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Client</dt>
                <dd class="text-sm">{{ project.company?.name ?? '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Status</dt>
                <dd class="text-sm">
                    <ProjectStatusBadge :status="project.status" />
                </dd>
            </div>
        </dl>
    </div>
</template>
