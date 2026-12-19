<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import type { SelectOption } from '@/types';
import type { PurchaseOrderFormData } from '@/types/forms';
import PurchaseOrderAmountsForm from './PurchaseOrderAmountsForm.vue';
import PurchaseOrderBasicDetailsForm from './PurchaseOrderBasicDetailsForm.vue';
import PurchaseOrderDatesForm from './PurchaseOrderDatesForm.vue';
import PurchaseOrderNotesForm from './PurchaseOrderNotesForm.vue';

defineProps<{
    form: PurchaseOrderFormData;
    errors: Partial<Record<keyof PurchaseOrderFormData, string>>;
    supplierOptions: SelectOption[];
    buyerOptions: SelectOption[];
    submitLabel: string;
    cancelHref: string;
    processing: boolean;
}>();

const emit = defineEmits<{
    (e: 'submit'): void;
    (e: 'update:form', value: PurchaseOrderFormData): void;
}>();
</script>

<template>
    <form class="space-y-8" @submit.prevent="emit('submit')">
        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-300">Basic details</h2>
            <PurchaseOrderBasicDetailsForm
                :form="form"
                :errors="errors"
                :supplier-options="supplierOptions"
                :buyer-options="buyerOptions"
                @update:form="emit('update:form', $event)"
            />
        </section>

        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-300">Notes</h2>
            <PurchaseOrderNotesForm
                :form="form"
                :errors="errors"
                @update:form="emit('update:form', $event)"
            />
        </section>

        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-300">Amounts</h2>
            <PurchaseOrderAmountsForm
                :form="form"
                :errors="errors"
                @update:form="emit('update:form', $event)"
            />
        </section>

        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-300">Dates</h2>
            <PurchaseOrderDatesForm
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
