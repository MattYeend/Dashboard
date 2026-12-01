<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { nullIfBlank, numberOrNull } from '@/lib/forms';
import { update as milestonesUpdate } from '@/routes/projects/milestones';
import type { Milestone, Project } from '@/types';
import type { MilestoneFormData } from '@/types/forms';
import MilestoneForm from './components/MilestoneForm.vue';

interface Props {
    project: Project;
    milestone: Milestone;
}

const props = defineProps<Props>();

const form = useForm<MilestoneFormData>({
    title: props.milestone.title,
    description: props.milestone.description,
    due_date: props.milestone.due_date,
    position: props.milestone.position,
});

function submit(): void {
    form.transform((data) => ({
        ...data,
        description: nullIfBlank(data.description),
        due_date: nullIfBlank(data.due_date),
        position: numberOrNull(data.position),
    })).put(
        milestonesUpdate.url({
            project: props.project.id,
            milestone: props.milestone.id,
        }),
    );
}
</script>

<template>
    <Head :title="`Edit ${milestone.title}`" />

    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Edit Milestone - {{ project.code }}
            </h1>
            <MilestoneForm
                v-model:title="form.title"
                v-model:description="form.description"
                v-model:position="form.position"
                v-model:due-date="form.due_date"
                :project="project"
                :is-editing="true"
                :processing="form.processing"
                :errors="form.errors"
                @submit="submit"
            />
        </div>
    </div>
</template>
