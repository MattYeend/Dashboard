<script setup lang="ts">
import { formatDate } from '@/lib/formatters';
import type { Project } from '@/types';

interface Props {
    project: Project;
}

defineProps<Props>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Dates</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-400">Start date</dt>
                <dd class="text-sm">{{ formatDate(project.start_date) }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Due date</dt>
                <dd class="text-sm">{{ formatDate(project.due_date) }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Completed</dt>
                <dd class="text-sm">{{ formatDate(project.completed_at) }}</dd>
            </div>
        </dl>
    </div>
</template>
