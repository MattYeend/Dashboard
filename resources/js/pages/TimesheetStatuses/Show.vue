<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import {
    destroy as timesheetStatusesDestroy,
    edit as timesheetStatusesEdit,
    index as timesheetStatusesIndex,
} from '@/routes/timesheet-statuses';
import type { PermissionsMeta, TimesheetStatus } from '@/types';
import TimesheetStatusAuditDetails from './components/TimesheetStatusAuditDetails.vue';
import TimesheetStatusBasicDetails from './components/TimesheetStatusBasicDetails.vue';
import TimesheetStatusColoursDetails from './components/TimesheetStatusColoursDetails.vue';

interface Props {
    timesheetStatus: TimesheetStatus;
    permissions_meta: PermissionsMeta;
    canEdit?: boolean;
    canDelete?: boolean;
}

const props = defineProps<Props>();

const deleteDialogOpen = ref(false);
const deleteProcessing = ref(false);

function requestDestroy(): void {
    if (!props.timesheetStatus?.id) {
        return;
    }

    deleteDialogOpen.value = true;
}

function destroy(): void {
    if (!props.timesheetStatus?.id) {
        return;
    }

    deleteProcessing.value = true;

    router.delete(timesheetStatusesDestroy.url(props.timesheetStatus.id), {
        onFinish: () => {
            deleteProcessing.value = false;
            deleteDialogOpen.value = false;
        },
    });
}
</script>

<template>
    <div class="py-6">
        <div class="mx-auto px-4 sm:px-6 lg:px-8">
            <div
                class="mb-6 flex flex-wrap items-center justify-between gap-4 border-b pb-4"
            >
                <h1 class="text-2xl font-semibold text-gray-300">
                    {{ timesheetStatus.title }}
                </h1>
                <div class="ml-auto flex flex-wrap gap-2">
                    <Button as-child variant="outline">
                        <Link :href="timesheetStatusesIndex.url()">Back</Link>
                    </Button>
                    <Button v-if="canEdit" as-child>
                        <Link
                            :href="
                                timesheetStatusesEdit.url(timesheetStatus.id)
                            "
                            >Edit</Link
                        >
                    </Button>
                    <button
                        v-if="canDelete"
                        type="button"
                        class="inline-flex items-center rounded-md px-4 py-2 text-sm font-medium text-red-600"
                        @click="requestDestroy"
                    >
                        Delete
                    </button>
                </div>
            </div>

            <div class="space-y-6">
                <TimesheetStatusBasicDetails
                    :timesheet-status="timesheetStatus"
                />
                <TimesheetStatusColoursDetails
                    :timesheet-status="timesheetStatus"
                />
                <TimesheetStatusAuditDetails
                    :timesheet-status="timesheetStatus"
                />
            </div>
        </div>

        <ConfirmDialog
            v-model:open="deleteDialogOpen"
            title="Delete timesheet status"
            description="This timesheet status will be moved to trash."
            confirm-label="Delete"
            :processing="deleteProcessing"
            @confirm="destroy"
        />
    </div>
</template>
