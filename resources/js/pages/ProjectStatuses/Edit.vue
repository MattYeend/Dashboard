<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { update as projectStatusesUpdate } from '@/routes/project-statuses';
import type { ProjectStatus } from '@/types';
import type { ProjectStatusFormData } from '@/types/forms';
import ProjectStatusForm from './components/ProjectStatusForm.vue';

const props = defineProps<{
    projectStatus: ProjectStatus;
}>();

const form = useForm<ProjectStatusFormData>({
    title: props.projectStatus.title,
    description: props.projectStatus.description,
    background_colour: props.projectStatus.background_colour,
    text_colour: props.projectStatus.text_colour,
});

function onFormUpdate(updated: ProjectStatusFormData): void {
    Object.assign(form, updated);
}

function submit(): void {
    form.put(projectStatusesUpdate.url(props.projectStatus.id));
}
</script>

<template>
    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Edit Project Status
            </h1>
            <ProjectStatusForm
                :form="form"
                :errors="form.errors"
                submit-label="Update Project Status"
                :processing="form.processing"
                @update:form="onFormUpdate"
                @submit="submit"
            />
        </div>
    </div>
</template>
