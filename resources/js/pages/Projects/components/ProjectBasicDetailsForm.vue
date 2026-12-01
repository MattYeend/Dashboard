<script setup lang="ts">
import type { InertiaFormProps } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import type { UserOption } from '@/types';
import type { ProjectFormData } from '@/types/forms';

interface Props {
    users: UserOption[];
    companies: UserOption[];
    errors: Partial<InertiaFormProps<ProjectFormData>['errors']>;
}

defineProps<Props>();

const name = defineModel<string>('name', { required: true });
const description = defineModel<string | null>('description', {
    default: null,
});
const ownerId = defineModel<number | null>('ownerId', { default: null });
const companyId = defineModel<number | null>('companyId', { default: null });
</script>

<template>
    <div class="space-y-4">
        <div>
            <Label for="name"
                >Name <span class="text-destructive">*</span></Label
            >
            <Input
                id="name"
                v-model="name"
                type="text"
                class="mt-1 block w-full"
                placeholder="Enter project name"
            />
            <InputError :message="errors.name" />
        </div>

        <div>
            <Label for="description">Description</Label>
            <Textarea
                id="description"
                :model-value="description ?? ''"
                class="mt-1 block w-full"
                rows="4"
                placeholder="Enter project description"
                @update:model-value="description = ($event as string) || null"
            />
            <InputError :message="errors.description" />
        </div>

        <div>
            <Label for="owner_id"
                >Owner <span class="text-destructive">*</span></Label
            >
            <Select v-model="ownerId">
                <SelectTrigger id="owner_id" class="mt-1 w-full">
                    <SelectValue placeholder="Select an owner" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="user in users"
                        :key="user.id"
                        :value="user.id"
                    >
                        {{ user.name }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <InputError :message="errors.owner_id" />
        </div>

        <div>
            <Label for="company_id">Client</Label>
            <Select v-model="companyId">
                <SelectTrigger id="company_id" class="mt-1 w-full">
                    <SelectValue placeholder="Select a client" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="company in companies"
                        :key="company.id"
                        :value="company.id"
                    >
                        {{ company.name }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <InputError :message="errors.company_id" />
        </div>
    </div>
</template>
