<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import {
    destroy as suppliersDestroy,
    edit as suppliersEdit,
    index as suppliersIndex,
} from '@/routes/suppliers';
import type { Supplier } from '@/types';
import SupplierAuditDetails from './components/SupplierAuditDetails.vue';
import SupplierBasicDetails from './components/SupplierBasicDetails.vue';
import SupplierTermsDetails from './components/SupplierTermsDetails.vue';

const props = defineProps<{
    supplier: Supplier;
    canEdit?: boolean;
    canDelete?: boolean;
}>();

const deleteDialogOpen = ref(false);
const deleteProcessing = ref(false);

function destroy(): void {
    deleteProcessing.value = true;

    router.delete(suppliersDestroy.url(props.supplier.id), {
        onFinish: () => {
            deleteProcessing.value = false;
            deleteDialogOpen.value = false;
        },
    });
}
</script>

<template>
    <Head :title="supplier.supplier_number" />

    <div class="py-6">
        <div class="mx-auto px-4 sm:px-6 lg:px-8">
            <div
                class="mb-6 flex flex-wrap items-center justify-between gap-4 border-b pb-4"
            >
                <h1 class="text-2xl font-semibold text-gray-300">
                    {{ supplier.supplier_number }}
                </h1>
                <div class="ml-auto flex flex-wrap gap-2">
                    <Button as-child variant="outline">
                        <Link :href="suppliersIndex.url()">Back</Link>
                    </Button>
                    <Button v-if="canEdit" as-child>
                        <Link :href="suppliersEdit.url(supplier.id)">Edit</Link>
                    </Button>
                    <button
                        v-if="canDelete"
                        type="button"
                        class="inline-flex items-center rounded-md px-4 py-2 text-sm font-medium text-red-600"
                        @click="deleteDialogOpen = true"
                    >
                        Delete
                    </button>
                </div>
            </div>

            <div class="space-y-6">
                <SupplierBasicDetails :supplier="supplier" />
                <SupplierTermsDetails :supplier="supplier" />
                <SupplierAuditDetails :supplier="supplier" />
            </div>
        </div>

        <ConfirmDialog
            v-model:open="deleteDialogOpen"
            title="Delete supplier"
            description="This supplier will be moved to trash."
            confirm-label="Delete"
            :processing="deleteProcessing"
            @confirm="destroy"
        />
    </div>
</template>
