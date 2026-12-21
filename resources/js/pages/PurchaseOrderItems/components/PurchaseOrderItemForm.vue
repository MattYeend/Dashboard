<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import type { SelectOption } from '@/types';
import type { PurchaseOrderItemFormData } from '@/types/forms';
import PurchaseOrderItemBasicDetailsForm from './PurchaseOrderItemBasicDetailsForm.vue';
import PurchaseOrderItemPricingForm from './PurchaseOrderItemPricingForm.vue';

defineProps<{
    form: PurchaseOrderItemFormData;
    errors: Partial<Record<keyof PurchaseOrderItemFormData, string>>;
    productOptions: SelectOption[];
    submitLabel: string;
    cancelHref: string;
    processing: boolean;
}>();

const emit = defineEmits<{
    (e: 'submit'): void;
    (e: 'update:form', value: PurchaseOrderItemFormData): void;
}>();
</script>

<template>
    <form class="space-y-8" @submit.prevent="emit('submit')">
        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-300">Basic details</h2>
            <PurchaseOrderItemBasicDetailsForm
                :form="form"
                :errors="errors"
                :product-options="productOptions"
                @update:form="emit('update:form', $event)"
            />
        </section>

        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-300">Pricing</h2>
            <PurchaseOrderItemPricingForm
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
