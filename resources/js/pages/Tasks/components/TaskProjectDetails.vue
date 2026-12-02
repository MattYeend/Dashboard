<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { show as projectsShow } from '@/routes/projects';
import type { Task } from '@/types';

interface Props {
    task: Task;
}

defineProps<Props>();
</script>

<template>
    <section class="space-y-2">
        <h3 class="text-lg font-semibold">Project</h3>
        <dl class="grid gap-4 md:grid-cols-2">
            <div>
                <dt class="text-sm text-muted-foreground">Project</dt>
                <dd>
                    <Link
                        v-if="task.project"
                        :href="projectsShow.url(task.project.id)"
                        class="underline"
                    >
                        {{ task.project.code }} {{ task.project.name }}
                    </Link>
                    <span v-else>None</span>
                </dd>
            </div>
            <div>
                <dt class="text-sm text-muted-foreground">Milestone</dt>
                <dd>{{ task.milestone?.title ?? 'None' }}</dd>
            </div>
        </dl>
    </section>
</template>
