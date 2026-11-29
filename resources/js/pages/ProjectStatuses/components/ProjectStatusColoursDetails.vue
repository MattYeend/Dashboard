<script setup lang="ts">
import type { ProjectStatus } from '@/types';
import ProjectStatusBadge from './ProjectStatusBadge.vue';

interface Props {
    projectStatus: ProjectStatus;
}

defineProps<Props>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Colours</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <dt class="text-xs text-gray-400">Background colour</dt>
                <dd class="text-sm">{{ projectStatus.background_colour }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Text colour</dt>
                <dd class="text-sm">{{ projectStatus.text_colour }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Preview</dt>
                <dd class="text-sm">
                    <ProjectStatusBadge
                        :title="projectStatus.title"
                        :background-colour="projectStatus.background_colour"
                        :text-colour="projectStatus.text_colour"
                    />
                </dd>
            </div>
        </dl>
    </div>
</template>
