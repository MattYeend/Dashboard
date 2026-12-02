<script setup lang="ts">
import type { TimesheetStatus } from '@/types';

defineProps<{
    title: TimesheetStatus['title'];
    backgroundColour: TimesheetStatus['background_colour'];
    textColour: TimesheetStatus['text_colour'];
}>();
</script>

<template>
    <span
        class="inline-block rounded-md border-2 px-2 py-0.5 text-xs font-medium"
        :style="{
            color: textColour,
            borderColor: backgroundColour,
        }"
    >
        {{ title }}
    </span>
</template>
