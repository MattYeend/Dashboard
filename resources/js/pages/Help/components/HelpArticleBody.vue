<script setup lang="ts">
defineProps<{
    body: string;
}>();
</script>

<template>
    <!--
        v-html is safe here. The server runs the body through Purifier::clean
        with the strict 'help' profile (no scripts, iframes, forms or styles)
        on every request, after it was also purified when it was saved.
        Never pass anything else to this component.
    -->
    <!-- eslint-disable vue/no-v-html -->
    <div
        class="space-y-4 text-sm leading-relaxed [&_a]:underline [&_h2]:text-lg [&_h2]:font-semibold [&_h3]:font-semibold [&_ol]:list-decimal [&_ol]:pl-6 [&_ul]:list-disc [&_ul]:pl-6"
        v-html="body"
    />
    <!-- eslint-enable vue/no-v-html -->
</template>
