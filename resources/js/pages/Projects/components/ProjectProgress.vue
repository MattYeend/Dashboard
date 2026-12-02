<script setup lang="ts">
interface ProjectProgressData {
    total: number;
    completed: number;
    percentage: number;
    overdue_milestones: number;
}

interface Props {
    progress: ProjectProgressData;
}

defineProps<Props>();
</script>

<template>
    <section class="space-y-2">
        <h3 class="text-lg font-semibold">Progress</h3>
        <p class="text-sm">
            {{ progress.percentage }}% complete ({{ progress.completed }} of
            {{ progress.total }} tasks)
        </p>
        <progress
            class="w-full"
            max="100"
            :value="progress.percentage"
            :aria-label="`Project progress ${progress.percentage}%`"
        >
            {{ progress.percentage }}%
        </progress>
        <p v-if="progress.overdue_milestones > 0" class="text-sm">
            Overdue milestones: {{ progress.overdue_milestones }}
        </p>
    </section>
</template>
