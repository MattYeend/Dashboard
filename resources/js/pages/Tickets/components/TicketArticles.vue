<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';

import PostVisibilityBadge from '@/pages/Posts/components/PostVisibilityBadge.vue';
import { show } from '@/routes/posts';
import { unlink } from '@/routes/tickets/articles';
import type { TicketArticle } from '@/types';

const props = defineProps<{
    ticketId: number;
    articles: TicketArticle[];
    canLink: boolean;
}>();

function detach(article: TicketArticle): void {
    router.delete(unlink.url({ ticket: props.ticketId, post: article.id }), {
        preserveScroll: true,
    });
}
</script>

<template>
    <section class="space-y-3">
        <h3 class="text-base font-semibold">Linked articles</h3>

        <p v-if="articles.length === 0" class="text-sm text-muted-foreground">
            No articles are linked to this ticket yet.
        </p>

        <ul v-else class="space-y-2">
            <li
                v-for="article in articles"
                :key="article.id"
                class="flex items-center justify-between gap-3"
            >
                <div class="flex items-center gap-2">
                    <Link
                        :href="show.url(article.id)"
                        class="text-sm font-medium underline-offset-4 hover:underline"
                    >
                        {{ article.title }}
                    </Link>
                    <PostVisibilityBadge :visibility="article.visibility" />
                </div>

                <button
                    v-if="canLink"
                    type="button"
                    class="text-sm text-destructive underline-offset-4 hover:underline"
                    @click="detach(article)"
                >
                    Unlink
                </button>
            </li>
        </ul>
    </section>
</template>
