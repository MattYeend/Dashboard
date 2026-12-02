<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { complete } from '@/routes/projects/milestones';
import type { ProjectMilestone } from '@/types';

interface Props {
    projectId: number;
    milestones: ProjectMilestone[];
    canComplete: boolean;
}

const props = defineProps<Props>();

const processingId = ref<number | null>(null);

function completeMilestone(milestone: ProjectMilestone): void {
    processingId.value = milestone.id;

    router.post(
        complete.url({ project: props.projectId, milestone: milestone.id }),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                processingId.value = null;
            },
        },
    );
}
</script>

<template>
    <section class="space-y-2">
        <h3 class="text-lg font-semibold">Milestones</h3>
        <p v-if="milestones.length === 0" class="text-sm text-muted-foreground">
            No milestones have been added to this project.
        </p>
        <ul v-else class="space-y-2">
            <li
                v-for="milestone in milestones"
                :key="milestone.id"
                class="flex items-center justify-between gap-4 border-b py-2"
            >
                <div>
                    <p class="font-medium">{{ milestone.title }}</p>
                    <p class="text-sm text-muted-foreground">
                        <template v-if="milestone.completed_at">
                            Completed {{ milestone.completed_at }}
                        </template>
                        <template v-else-if="milestone.due_date">
                            Due {{ milestone.due_date }}
                        </template>
                    </p>
                </div>
                <Button
                    v-if="canComplete && !milestone.completed_at"
                    type="button"
                    variant="outline"
                    :disabled="processingId === milestone.id"
                    @click="completeMilestone(milestone)"
                >
                    Complete
                </Button>
            </li>
        </ul>
    </section>
</template>
