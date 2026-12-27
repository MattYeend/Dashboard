<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import type { ExpenseFormData, ExpenseFormOptions } from '@/types/forms';
import ExpenseAmountsForm from './ExpenseAmountsForm.vue';
import ExpenseBasicDetailsForm from './ExpenseBasicDetailsForm.vue';
import ExpensePaymentDetailsForm from './ExpensePaymentDetailsForm.vue';
import ExpensePurchaseDetailsForm from './ExpensePurchaseDetailsForm.vue';

defineProps<{
    form: ExpenseFormData;
    errors: Partial<Record<keyof ExpenseFormData, string>>;
    options: ExpenseFormOptions;
    submitLabel: string;
    cancelHref: string;
    processing: boolean;
}>();

const emit = defineEmits<{
    (e: 'submit'): void;
    (e: 'update:form', value: ExpenseFormData): void;
}>();
</script>

<template>
    <form class="space-y-8" @submit.prevent="emit('submit')">
        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-300">Basic details</h2>
            <ExpenseBasicDetailsForm
                :form="form"
                :errors="errors"
                :categories="options.categories"
                @update:form="emit('update:form', $event)"
            />
        </section>

        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-300">
                Supplier and purchase order
            </h2>
            <ExpensePurchaseDetailsForm
                :form="form"
                :errors="errors"
                :options="options"
                @update:form="emit('update:form', $event)"
            />
        </section>

        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-300">Amounts</h2>
            <ExpenseAmountsForm
                :form="form"
                :errors="errors"
                :currencies="options.currencies"
                @update:form="emit('update:form', $event)"
            />
        </section>

        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-gray-300">Payment</h2>
            <ExpensePaymentDetailsForm
                :form="form"
                :errors="errors"
                :payment-methods="options.paymentMethods"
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
