<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import type { PurchaseOrderStatusFormData } from '@/types/forms';
import PurchaseOrderStatusBasicDetailsForm from './PurchaseOrderStatusBasicDetailsForm.vue';
import PurchaseOrderStatusColourForm from './PurchaseOrderStatusColourForm.vue';

defineProps<{
    form: PurchaseOrderStatusFormData;
    errors: Partial<Record<keyof PurchaseOrderStatusFormData, string>>;
    submitLabel: string;
    cancelHref: string;
    processing: boolean;
}>();

const emit = defineEmits<{
    (e: 'submit'): void;
    (e: 'update:form', value: PurchaseOrderStatusFormData): void;
}>();
</script>

<template>
    <form class="space-y-8" @submit.prevent="emit('submit')">
        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-300">Basic details</h2>
            <PurchaseOrderStatusBasicDetailsForm
                :form="form"
                :errors="errors"
                @update:form="emit('update:form', $event)"
            />
        </section>

        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-300">Colours</h2>
            <PurchaseOrderStatusColourForm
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
