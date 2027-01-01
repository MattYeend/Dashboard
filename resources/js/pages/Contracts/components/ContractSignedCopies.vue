<script setup lang="ts">
import AttachmentList from '@/pages/Attachments/components/AttachmentList.vue';
import AttachmentUploader from '@/pages/Attachments/components/AttachmentUploader.vue';
import type { Attachment } from '@/types';

defineProps<{
    contractId: number;
    attachments: Attachment[];
    canUpload: boolean;
    canDelete: boolean;
}>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-lg font-semibold">Signed copies</h2>

        <p v-if="!attachments.length" class="mb-4 text-sm text-gray-400">
            No signed copies attached.
        </p>
        <AttachmentList
            v-else
            class="mb-4"
            :attachments="attachments"
            :can-delete="canDelete"
        />

        <AttachmentUploader
            v-if="canUpload"
            attachable-type="contract"
            :attachable-id="contractId"
        />
    </div>
</template>
