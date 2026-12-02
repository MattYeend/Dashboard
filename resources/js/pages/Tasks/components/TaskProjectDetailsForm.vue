<script setup lang="ts">
import type { InertiaFormProps } from '@inertiajs/vue3';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { MilestoneOption, ProjectOption } from '@/types';
import type { TaskFormData } from '@/types/forms';

interface Props {
    projectOptions: ProjectOption[];
    milestoneOptions: MilestoneOption[];
    errors: Partial<InertiaFormProps<TaskFormData>['errors']>;
}

const props = defineProps<Props>();

const NONE = 'none';

const projectId = defineModel<number | null>('projectId', { default: null });
const milestoneId = defineModel<number | null>('milestoneId', {
    default: null,
});

const projectSelectValue = computed<string>(() =>
    projectId.value === null ? NONE : String(projectId.value),
);

const milestoneSelectValue = computed<string>(() =>
    milestoneId.value === null ? NONE : String(milestoneId.value),
);

const filteredMilestones = computed<MilestoneOption[]>(() =>
    projectId.value === null
        ? []
        : props.milestoneOptions.filter(
              (milestone) => milestone.project_id === projectId.value,
          ),
);

function toNumberOrNull(value: unknown): number | null {
    if (typeof value !== 'string' || value === NONE || value === '') {
        return null;
    }

    return Number(value);
}

function onProjectChange(value: unknown): void {
    const next = toNumberOrNull(value);

    if (next !== projectId.value) {
        milestoneId.value = null;
    }

    projectId.value = next;
}

function onMilestoneChange(value: unknown): void {
    milestoneId.value = toNumberOrNull(value);
}
</script>

<template>
    <div class="space-y-4">
        <div>
            <Label for="project_id">Project</Label>
            <Select
                :model-value="projectSelectValue"
                @update:model-value="onProjectChange"
            >
                <SelectTrigger id="project_id" class="mt-1 w-full">
                    <SelectValue placeholder="No project" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem :value="NONE">No project</SelectItem>
                    <SelectItem
                        v-for="project in projectOptions"
                        :key="project.id"
                        :value="String(project.id)"
                    >
                        {{ project.label }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <InputError :message="errors.project_id" />
        </div>

        <div>
            <Label for="milestone_id">Milestone</Label>
            <Select
                :model-value="milestoneSelectValue"
                :disabled="projectId === null"
                @update:model-value="onMilestoneChange"
            >
                <SelectTrigger id="milestone_id" class="mt-1 w-full">
                    <SelectValue placeholder="No milestone" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem :value="NONE">No milestone</SelectItem>
                    <SelectItem
                        v-for="milestone in filteredMilestones"
                        :key="milestone.id"
                        :value="String(milestone.id)"
                    >
                        {{ milestone.label }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <InputError :message="errors.milestone_id" />
        </div>
    </div>
</template>
