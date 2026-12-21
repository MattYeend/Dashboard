<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import {
    destroy as purchaseOrderItemsDestroy,
    edit as purchaseOrderItemsEdit,
    index as purchaseOrderItemsIndex,
} from '@/routes/purchase-orders/purchase-order-items';
import type { PurchaseOrderItem } from '@/types';
import PurchaseOrderItemAuditDetails from './components/PurchaseOrderItemAuditDetails.vue';
import PurchaseOrderItemBasicDetails from './components/PurchaseOrderItemBasicDetails.vue';
import PurchaseOrderItemPricingDetails from './components/PurchaseOrderItemPricingDetails.vue';
import PurchaseOrderItemReceivingDetails from './components/PurchaseOrderItemReceivingDetails.vue';

const props = defineProps<{
    purchaseOrderItem: PurchaseOrderItem;
    canEdit?: boolean;
    canDelete?: boolean;
}>();

const routeParams = {
    purchaseOrder: props.purchaseOrderItem.purchase_order_id,
    purchaseOrderItem: props.purchaseOrderItem.id,
};

const deleteDialogOpen = ref(false);
const deleteProcessing = ref(false);

function destroy(): void {
    deleteProcessing.value = true;

    router.delete(purchaseOrderItemsDestroy.url(routeParams), {
        onFinish: () => {
            deleteProcessing.value = false;
            deleteDialogOpen.value = false;
        },
    });
}
</script>

<template>
    <Head :title="purchaseOrderItem.name" />

    <div class="py-6">
        <div class="mx-auto px-4 sm:px-6 lg:px-8">
            <div
                class="mb-6 flex flex-wrap items-center justify-between gap-4 border-b pb-4"
            >
                <h1 class="text-2xl font-semibold text-gray-300">
                    {{ purchaseOrderItem.name }}
                </h1>
                <div class="ml-auto flex flex-wrap gap-2">
                    <Button as-child variant="outline">
                        <Link
                            :href="
                                purchaseOrderItemsIndex.url({
                                    purchaseOrder:
                                        purchaseOrderItem.purchase_order_id,
                                })
                            "
                            >Back</Link
                        >
                    </Button>
                    <Button v-if="canEdit" as-child>
                        <Link :href="purchaseOrderItemsEdit.url(routeParams)"
                            >Edit</Link
                        >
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
                <PurchaseOrderItemBasicDetails
                    :purchase-order-item="purchaseOrderItem"
                />
                <PurchaseOrderItemPricingDetails
                    :purchase-order-item="purchaseOrderItem"
                />
                <PurchaseOrderItemReceivingDetails
                    :purchase-order-item="purchaseOrderItem"
                />
                <PurchaseOrderItemAuditDetails
                    :purchase-order-item="purchaseOrderItem"
                />
            </div>
        </div>

        <ConfirmDialog
            v-model:open="deleteDialogOpen"
            title="Delete purchase order item"
            description="This purchase order item will be moved to trash."
            confirm-label="Delete"
            :processing="deleteProcessing"
            @confirm="destroy"
        />
    </div>
</template>
