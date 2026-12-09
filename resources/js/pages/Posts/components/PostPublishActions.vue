<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

import { Button } from '@/components/ui/button';
import { publish, unpublish } from '@/routes/posts';
import type { Post } from '@/types';

const props = defineProps<{
    post: Pick<Post, 'id' | 'visibility'>;
    canPublish: boolean;
}>();

const processing = ref(false);
const categoriesError = ref<string | null>(null);

const isPublic = computed(() => props.post.visibility === 'public');

function submit(): void {
    const route = isPublic.value ? unpublish : publish;

    processing.value = true;
    categoriesError.value = null;

    router.post(
        route.url(props.post.id),
        {},
        {
            preserveScroll: true,
            onError: (errors) => {
                categoriesError.value = errors.categories ?? null;
            },
            onFinish: () => {
                processing.value = false;
            },
        },
    );
}
</script>

<template>
    <div v-if="canPublish" class="space-y-2">
        <Button
            type="button"
            :variant="isPublic ? 'outline' : 'default'"
            :disabled="processing"
            @click="submit"
        >
            {{ isPublic ? 'Unpublish' : 'Publish' }}
        </Button>

        <p v-if="categoriesError" class="text-sm text-destructive">
            {{ categoriesError }}
        </p>
    </div>
</template>
