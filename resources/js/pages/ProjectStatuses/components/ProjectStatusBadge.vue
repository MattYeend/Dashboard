<script setup lang="ts">
import type { ProjectStatus } from '@/types';

defineProps<{
    title: ProjectStatus['title'];
    backgroundColour: ProjectStatus['background_colour'];
    textColour: ProjectStatus['text_colour'];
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
