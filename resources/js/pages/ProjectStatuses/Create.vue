<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { store as projectStatusesStore } from '@/routes/project-statuses';
import type { ProjectStatusFormData } from '@/types/forms';
import ProjectStatusForm from './components/ProjectStatusForm.vue';

const form = useForm<ProjectStatusFormData>({
    title: '',
    description: null,
    background_colour: '#e2e8f0',
    text_colour: '#1a202c',
});

function onFormUpdate(updated: ProjectStatusFormData): void {
    Object.assign(form, updated);
}

function submit(): void {
    form.post(projectStatusesStore.url());
}
</script>

<template>
    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Create Project Status
            </h1>
            <ProjectStatusForm
                :form="form"
                :errors="form.errors"
                submit-label="Create Project Status"
                :processing="form.processing"
                @update:form="onFormUpdate"
                @submit="submit"
            />
        </div>
    </div>
</template>
