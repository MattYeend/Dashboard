<script setup lang="ts">
import { computed } from 'vue';

import { Badge } from '@/components/ui/badge';
import type { KnowledgeBaseVisibility } from '@/types';

const props = defineProps<{
    visibility: KnowledgeBaseVisibility;
}>();

const label = computed(() =>
    props.visibility === 'public' ? 'Public' : 'Internal',
);
const variant = computed(() =>
    props.visibility === 'public' ? 'default' : 'secondary',
);
</script>

<template>
    <Badge :variant="variant">{{ label }}</Badge>
</template>
