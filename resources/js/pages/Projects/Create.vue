<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { nullIfBlank, numberOrNull } from '@/lib/forms';
import { store as projectsStore } from '@/routes/projects';
import type { UserOption } from '@/types';
import type { ProjectFormData } from '@/types/forms';
import ProjectForm from './components/ProjectForm.vue';

defineProps<{
    users: UserOption[];
    companies: UserOption[];
}>();

const form = useForm<ProjectFormData>({
    name: '',
    description: null,
    owner_id: null,
    company_id: null,
    start_date: null,
    due_date: null,
    budget_hours: null,
});

function submit(): void {
    form.transform((data) => ({
        ...data,
        description: nullIfBlank(data.description),
        owner_id: numberOrNull(data.owner_id),
        company_id: numberOrNull(data.company_id),
        start_date: nullIfBlank(data.start_date),
        due_date: nullIfBlank(data.due_date),
        budget_hours: nullIfBlank(data.budget_hours),
    })).post(projectsStore.url());
}
</script>

<template>
    <Head title="Create project" />

    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold text-gray-300">
                Create Project
            </h1>
            <ProjectForm
                v-model:name="form.name"
                v-model:description="form.description"
                v-model:owner-id="form.owner_id"
                v-model:company-id="form.company_id"
                v-model:start-date="form.start_date"
                v-model:due-date="form.due_date"
                v-model:budget-hours="form.budget_hours"
                :is-editing="false"
                :processing="form.processing"
                :users="users"
                :companies="companies"
                :errors="form.errors"
                @submit="submit"
            />
        </div>
    </div>
</template>
