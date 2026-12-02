<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { show as tasksShow } from '@/routes/tasks';
import type { Task } from '@/types';

interface Props {
    tasks: Task[];
}

defineProps<Props>();
</script>

<template>
    <section class="space-y-2">
        <h3 class="text-lg font-semibold">Tasks</h3>
        <p v-if="tasks.length === 0" class="text-sm text-muted-foreground">
            No tasks have been linked to this project.
        </p>
        <table v-else class="w-full text-left text-sm">
            <thead>
                <tr>
                    <th class="py-2 pr-4">Title</th>
                    <th class="py-2 pr-4">Status</th>
                    <th class="py-2 pr-4">Assignee</th>
                    <th class="py-2">Due date</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="task in tasks" :key="task.id" class="border-t">
                    <td class="py-2 pr-4">
                        <Link :href="tasksShow.url(task.id)" class="underline">
                            {{ task.title }}
                        </Link>
                    </td>
                    <td class="py-2 pr-4">
                        <span
                            v-if="task.status"
                            class="rounded-md border px-2 py-0.5"
                        >
                            {{ task.status.title }}
                        </span>
                    </td>
                    <td class="py-2 pr-4">{{ task.assignee?.name ?? '' }}</td>
                    <td class="py-2">{{ task.due_date ?? '' }}</td>
                </tr>
            </tbody>
        </table>
    </section>
</template>
