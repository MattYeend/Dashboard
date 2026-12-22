<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import {
    destroy as purchaseOrdersDestroy,
    edit as purchaseOrdersEdit,
    index as purchaseOrdersIndex,
} from '@/routes/purchase-orders';
import { index as purchaseOrderItemsIndex } from '@/routes/purchase-orders/purchase-order-items';
import type { PurchaseOrder, PurchaseOrderItem } from '@/types';
import PurchaseOrderActions from './components/PurchaseOrderActions.vue';
import PurchaseOrderAmountsDetails from './components/PurchaseOrderAmountsDetails.vue';
import PurchaseOrderAuditDetails from './components/PurchaseOrderAuditDetails.vue';
import PurchaseOrderBasicDetails from './components/PurchaseOrderBasicDetails.vue';
import PurchaseOrderDatesDetails from './components/PurchaseOrderDatesDetails.vue';
import PurchaseOrderNotesDetails from './components/PurchaseOrderNotesDetails.vue';
import PurchaseOrderReceiveForm from './components/PurchaseOrderReceiveForm.vue';

const props = defineProps<{
    purchaseOrder: PurchaseOrder;
    canEdit?: boolean;
    canDelete?: boolean;
    workflow: { can_send: boolean; can_receive: boolean; can_cancel: boolean };
    receivableItems: PurchaseOrderItem[];
}>();

const deleteDialogOpen = ref(false);
const deleteProcessing = ref(false);

function destroy(): void {
    deleteProcessing.value = true;

    router.delete(purchaseOrdersDestroy.url(props.purchaseOrder.id), {
        onFinish: () => {
            deleteProcessing.value = false;
            deleteDialogOpen.value = false;
        },
    });
}
</script>

<template>
    <Head :title="purchaseOrder.po_number" />

    <div class="py-6">
        <div class="mx-auto px-4 sm:px-6 lg:px-8">
            <div
                class="mb-6 flex flex-wrap items-center justify-between gap-4 border-b pb-4"
            >
                <h1 class="text-2xl font-semibold text-gray-300">
                    {{ purchaseOrder.po_number }}
                </h1>
                <div class="ml-auto flex flex-wrap gap-2">
                    <Button as-child variant="outline">
                        <Link :href="purchaseOrdersIndex.url()">Back</Link>
                    </Button>
                    <Button as-child variant="outline">
                        <Link
                            :href="
                                purchaseOrderItemsIndex.url({
                                    purchaseOrder: purchaseOrder.id,
                                })
                            "
                            >Order lines</Link
                        >
                    </Button>
                    <Button v-if="canEdit" as-child>
                        <Link :href="purchaseOrdersEdit.url(purchaseOrder.id)"
                            >Edit</Link
                        >
                    </Button>
                    <PurchaseOrderActions
                        :purchase-order-id="purchaseOrder.id"
                        :can-send="workflow.can_send"
                        :can-cancel="workflow.can_cancel"
                    />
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
                <PurchaseOrderBasicDetails :purchase-order="purchaseOrder" />
                <PurchaseOrderNotesDetails :purchase-order="purchaseOrder" />
                <PurchaseOrderAmountsDetails :purchase-order="purchaseOrder" />
                <PurchaseOrderDatesDetails :purchase-order="purchaseOrder" />
                <PurchaseOrderAuditDetails :purchase-order="purchaseOrder" />

                <section v-if="workflow.can_receive" class="space-y-2">
                    <h2 class="text-lg font-semibold">Receive goods</h2>
                    <PurchaseOrderReceiveForm
                        :purchase-order-id="purchaseOrder.id"
                        :items="receivableItems"
                    />
                </section>
            </div>
        </div>

        <ConfirmDialog
            v-model:open="deleteDialogOpen"
            title="Delete purchase order"
            description="This purchase order will be moved to trash."
            confirm-label="Delete"
            :processing="deleteProcessing"
            @confirm="destroy"
        />
    </div>
</template>
