<script setup lang="ts">
import TimesheetStatusBadge from '@/pages/TimesheetStatuses/components/TimesheetStatusBadge.vue';
import type { Timesheet } from '@/types';

defineProps<{
    status?: Timesheet['status'];
}>();
</script>

<template>
    <TimesheetStatusBadge
        v-if="status"
        :title="status.title"
        :background-colour="status.background_colour ?? ''"
        :text-colour="status.text_colour ?? ''"
    />
    <span v-else>-</span>
</template>
