<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import PostVisibilityBadge from '@/pages/Posts/components/PostVisibilityBadge.vue';
import { link, suggest } from '@/routes/tickets/articles';
import type { ArticleSuggestion } from '@/types';

const DEBOUNCE_MS = 300;

const props = defineProps<{
    ticketId: number;
}>();

const term = ref('');
const results = ref<ArticleSuggestion[]>([]);
const loading = ref(false);
const failed = ref(false);
const attachingId = ref<number | null>(null);

let timer: ReturnType<typeof setTimeout> | undefined;
let controller: AbortController | undefined;

async function load(): Promise<void> {
    controller?.abort();
    controller = new AbortController();

    loading.value = true;
    failed.value = false;

    try {
        const response = await fetch(
            suggest.url(props.ticketId, { query: { q: term.value } }),
            {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                signal: controller.signal,
            },
        );

        if (!response.ok) {
            throw new Error(`Request failed with status ${response.status}`);
        }

        const payload = (await response.json()) as {
            data: ArticleSuggestion[];
        };

        results.value = payload.data;
        loading.value = false;
    } catch (error) {
        // A newer request has replaced this one, so leave the loading state alone.
        if ((error as Error).name === 'AbortError') {
            return;
        }

        results.value = [];
        failed.value = true;
        loading.value = false;
    }
}

function attach(article: ArticleSuggestion): void {
    attachingId.value = article.id;

    router.post(
        link.url(props.ticketId),
        { post_id: article.id },
        {
            preserveScroll: true,
            onSuccess: () => {
                void load();
            },
            onFinish: () => {
                attachingId.value = null;
            },
        },
    );
}

watch(term, () => {
    clearTimeout(timer);
    timer = setTimeout(() => {
        void load();
    }, DEBOUNCE_MS);
});

onMounted(() => {
    void load();
});

onBeforeUnmount(() => {
    clearTimeout(timer);
    controller?.abort();
});
</script>

<template>
    <section class="space-y-3">
        <h3 class="text-base font-semibold">Suggested articles</h3>

        <input
            v-model="term"
            type="search"
            maxlength="200"
            placeholder="Search articles (defaults to the ticket title)"
            class="w-full rounded-md border px-3 py-2 text-sm"
        />

        <p v-if="loading" class="text-sm text-muted-foreground">Searching...</p>
        <p v-else-if="failed" class="text-sm text-destructive">
            Suggestions could not be loaded. Try again in a moment.
        </p>
        <p
            v-else-if="results.length === 0"
            class="text-sm text-muted-foreground"
        >
            No matching articles found.
        </p>

        <ul v-else class="space-y-2">
            <li
                v-for="article in results"
                :key="article.id"
                class="flex items-center justify-between gap-3"
            >
                <div class="flex items-center gap-2">
                    <span class="text-sm font-medium">{{ article.title }}</span>
                    <PostVisibilityBadge :visibility="article.visibility" />
                    <Badge v-if="article.is_faq" variant="outline">FAQ</Badge>
                </div>

                <Button
                    type="button"
                    size="sm"
                    :disabled="attachingId === article.id"
                    @click="attach(article)"
                >
                    Attach
                </Button>
            </li>
        </ul>
    </section>
</template>
