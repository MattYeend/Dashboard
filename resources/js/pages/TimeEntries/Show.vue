<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/formatters';
import {
    destroy as timeEntriesDestroy,
    edit as timeEntriesEdit,
    index as timeEntriesIndex,
} from '@/routes/time-entries';
import type { TimeEntry } from '@/types';
import TimeEntryAuditDetails from './components/TimeEntryAuditDetails.vue';
import TimeEntryBasicDetails from './components/TimeEntryBasicDetails.vue';
import TimeEntryWorkItemDetails from './components/TimeEntryWorkItemDetails.vue';

const props = defineProps<{
    timeEntry: TimeEntry;
    canEdit?: boolean;
    canDelete?: boolean;
}>();

const deleteDialogOpen = ref(false);
const deleteProcessing = ref(false);

function destroy(): void {
    deleteProcessing.value = true;

    router.delete(timeEntriesDestroy.url(props.timeEntry.id), {
        onFinish: () => {
            deleteProcessing.value = false;
            deleteDialogOpen.value = false;
        },
    });
}
</script>

<template>
    <Head title="Time entry" />

    <div class="py-6">
        <div class="mx-auto px-4 sm:px-6 lg:px-8">
            <div
                class="mb-6 flex flex-wrap items-center justify-between gap-4 border-b pb-4"
            >
                <h1 class="text-2xl font-semibold text-gray-300">
                    Time entry for {{ formatDate(timeEntry.entry_date) }}
                </h1>
                <div class="ml-auto flex flex-wrap gap-2">
                    <Button as-child variant="outline">
                        <Link :href="timeEntriesIndex.url()">Back</Link>
                    </Button>
                    <Button v-if="canEdit" as-child>
                        <Link :href="timeEntriesEdit.url(timeEntry.id)"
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
                <TimeEntryBasicDetails :time-entry="timeEntry" />
                <TimeEntryWorkItemDetails :time-entry="timeEntry" />
                <TimeEntryAuditDetails :time-entry="timeEntry" />
            </div>
        </div>

        <ConfirmDialog
            v-model:open="deleteDialogOpen"
            title="Delete time entry"
            description="This time entry will be moved to trash."
            confirm-label="Delete"
            :processing="deleteProcessing"
            @confirm="destroy"
        />
    </div>
</template>
