<script setup lang="ts">
import type { ProjectStatus } from '@/types';

interface Props {
    projectStatus: ProjectStatus;
}

defineProps<Props>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Basic details</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-400">Title</dt>
                <dd class="text-sm">{{ projectStatus.title }}</dd>
            </div>
            <div v-if="projectStatus.system_key">
                <dt class="text-xs text-gray-400">System key</dt>
                <dd class="text-sm">{{ projectStatus.system_key }}</dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs text-gray-400">Description</dt>
                <dd class="text-sm whitespace-pre-line">
                    {{ projectStatus.description ?? '-' }}
                </dd>
            </div>
        </dl>
    </div>
</template>
