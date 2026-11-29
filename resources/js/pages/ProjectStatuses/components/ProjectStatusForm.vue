<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { index as projectStatusesIndex } from '@/routes/project-statuses';
import type { ProjectStatusFormData } from '@/types/forms';
import ProjectStatusBasicDetailsForm from './ProjectStatusBasicDetailsForm.vue';
import ProjectStatusColoursForm from './ProjectStatusColoursForm.vue';

defineProps<{
    form: ProjectStatusFormData;
    errors: Partial<Record<keyof ProjectStatusFormData, string>>;
    submitLabel: string;
    processing: boolean;
}>();

const emit = defineEmits<{
    (e: 'submit'): void;
    (e: 'update:form', value: ProjectStatusFormData): void;
}>();
</script>

<template>
    <form class="space-y-8" @submit.prevent="emit('submit')">
        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-300">Basic details</h2>
            <ProjectStatusBasicDetailsForm
                :form="form"
                :errors="errors"
                @update:form="emit('update:form', $event)"
            />
        </section>

        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-300">Colours</h2>
            <ProjectStatusColoursForm
                :form="form"
                :errors="errors"
                @update:form="emit('update:form', $event)"
            />
        </section>

        <div class="flex items-center justify-end space-x-3">
            <Button as-child variant="outline">
                <Link :href="projectStatusesIndex.url()">Cancel</Link>
            </Button>
            <Button type="submit" :disabled="processing">
                {{ submitLabel }}
            </Button>
        </div>
    </form>
</template>
