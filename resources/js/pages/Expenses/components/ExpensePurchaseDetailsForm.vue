<script setup lang="ts">
import { computed } from 'vue';
import type { ExpenseFormData, ExpenseFormOptions } from '@/types/forms';
import ExpenseSelectField from './ExpenseSelectField.vue';

const props = defineProps<{
    form: ExpenseFormData;
    errors: Partial<Record<keyof ExpenseFormData, string>>;
    options: ExpenseFormOptions;
}>();

const emit = defineEmits<{
    (e: 'update:form', value: ExpenseFormData): void;
}>();

function update<K extends keyof ExpenseFormData>(
    field: K,
    value: ExpenseFormData[K],
): void {
    emit('update:form', { ...props.form, [field]: value });
}

const suppliers = computed(() =>
    props.options.supplierOptions.map((supplier) => ({
        value: String(supplier.id),
        label: supplier.name,
    })),
);

const purchaseOrders = computed(() =>
    props.options.purchaseOrderOptions.map((order) => ({
        value: String(order.id),
        label: order.po_number,
    })),
);
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <ExpenseSelectField
            id="supplier_id"
            label="Supplier"
            placeholder="Select supplier"
            none-label="No supplier"
            :model-value="form.supplier_id"
            :options="suppliers"
            :error="errors.supplier_id"
            @update:model-value="update('supplier_id', $event)"
        />

        <ExpenseSelectField
            id="purchase_order_id"
            label="Purchase order"
            placeholder="Select purchase order"
            none-label="No purchase order"
            :model-value="form.purchase_order_id"
            :options="purchaseOrders"
            :error="errors.purchase_order_id"
            @update:model-value="update('purchase_order_id', $event)"
        />
    </div>
</template>
