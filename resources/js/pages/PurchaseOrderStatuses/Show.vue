<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import {
    destroy as purchaseOrderStatusesDestroy,
    edit as purchaseOrderStatusesEdit,
    index as purchaseOrderStatusesIndex,
} from '@/routes/purchase-order-statuses';
import type { PurchaseOrderStatus } from '@/types';
import PurchaseOrderStatusAuditDetails from './components/PurchaseOrderStatusAuditDetails.vue';
import PurchaseOrderStatusBasicDetails from './components/PurchaseOrderStatusBasicDetails.vue';
import PurchaseOrderStatusColourDetails from './components/PurchaseOrderStatusColourDetails.vue';

const props = defineProps<{
    purchaseOrderStatus: PurchaseOrderStatus;
    canEdit?: boolean;
    canDelete?: boolean;
}>();

const deleteDialogOpen = ref(false);
const deleteProcessing = ref(false);

function destroy(): void {
    deleteProcessing.value = true;

    router.delete(
        purchaseOrderStatusesDestroy.url(props.purchaseOrderStatus.id),
        {
            onFinish: () => {
                deleteProcessing.value = false;
                deleteDialogOpen.value = false;
            },
        },
    );
}
</script>

<template>
    <Head :title="purchaseOrderStatus.title" />

    <div class="py-6">
        <div class="mx-auto px-4 sm:px-6 lg:px-8">
            <div
                class="mb-6 flex flex-wrap items-center justify-between gap-4 border-b pb-4"
            >
                <h1 class="text-2xl font-semibold text-gray-300">
                    {{ purchaseOrderStatus.title }}
                </h1>
                <div class="ml-auto flex flex-wrap gap-2">
                    <Button as-child variant="outline">
                        <Link :href="purchaseOrderStatusesIndex.url()"
                            >Back</Link
                        >
                    </Button>
                    <Button v-if="canEdit" as-child>
                        <Link
                            :href="
                                purchaseOrderStatusesEdit.url(
                                    purchaseOrderStatus.id,
                                )
                            "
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
                <PurchaseOrderStatusBasicDetails
                    :purchase-order-status="purchaseOrderStatus"
                />
                <PurchaseOrderStatusColourDetails
                    :purchase-order-status="purchaseOrderStatus"
                />
                <PurchaseOrderStatusAuditDetails
                    :purchase-order-status="purchaseOrderStatus"
                />
            </div>
        </div>

        <ConfirmDialog
            v-model:open="deleteDialogOpen"
            title="Delete purchase order status"
            description="This purchase order status will be moved to trash."
            confirm-label="Delete"
            :processing="deleteProcessing"
            @confirm="destroy"
        />
    </div>
</template>
