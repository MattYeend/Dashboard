<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { nullIfBlank, numberOrNull } from '@/lib/forms';
import { store as milestonesStore } from '@/routes/projects/milestones';
import type { Project } from '@/types';
import type { MilestoneFormData } from '@/types/forms';
import MilestoneForm from './components/MilestoneForm.vue';

interface Props {
    project: Project;
}

const props = defineProps<Props>();

const form = useForm<MilestoneFormData>({
    title: '',
    description: null,
    due_date: null,
    position: null,
});

function submit(): void {
    form.transform((data) => ({
        ...data,
        description: nullIfBlank(data.description),
        due_date: nullIfBlank(data.due_date),
        position: numberOrNull(data.position),
    })).post(milestonesStore.url({ project: props.project.id }));
}
</script>

<template>
    <Head :title="`Create milestone - ${project.code}`" />

    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Add Milestone - {{ project.code }}
            </h1>
            <MilestoneForm
                v-model:title="form.title"
                v-model:description="form.description"
                v-model:position="form.position"
                v-model:due-date="form.due_date"
                :project="project"
                :is-editing="false"
                :processing="form.processing"
                :errors="form.errors"
                @submit="submit"
            />
        </div>
    </div>
</template>
