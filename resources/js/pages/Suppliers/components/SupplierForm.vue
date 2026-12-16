<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import type { SelectOption } from '@/types';
import type { SupplierFormData } from '@/types/forms';
import SupplierBasicDetailsForm from './SupplierBasicDetailsForm.vue';
import SupplierTermsForm from './SupplierTermsForm.vue';

defineProps<{
    form: SupplierFormData;
    errors: Partial<Record<keyof SupplierFormData, string>>;
    accountManagerOptions: SelectOption[];
    submitLabel: string;
    cancelHref: string;
    processing: boolean;
}>();

const emit = defineEmits<{
    (e: 'submit'): void;
    (e: 'update:form', value: SupplierFormData): void;
}>();
</script>

<template>
    <form class="space-y-8" @submit.prevent="emit('submit')">
        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-300">Basic details</h2>
            <SupplierBasicDetailsForm
                :form="form"
                :errors="errors"
                :account-manager-options="accountManagerOptions"
                @update:form="emit('update:form', $event)"
            />
        </section>

        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-300">Terms</h2>
            <SupplierTermsForm
                :form="form"
                :errors="errors"
                @update:form="emit('update:form', $event)"
            />
        </section>

        <div class="flex items-center justify-end space-x-3">
            <Button as-child variant="outline">
                <Link :href="cancelHref">Cancel</Link>
            </Button>
            <Button type="submit" :disabled="processing">
                {{ submitLabel }}
            </Button>
        </div>
    </form>
</template>
