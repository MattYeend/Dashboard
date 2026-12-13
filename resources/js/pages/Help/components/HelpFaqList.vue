<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { show } from '@/routes/help';
import type { HelpArticleSummary } from '@/types';

defineProps<{
    organisation: string;
    articles: HelpArticleSummary[];
}>();
</script>

<template>
    <section
        v-if="articles.length > 0"
        class="space-y-3"
        aria-labelledby="help-faq-heading"
    >
        <h2 id="help-faq-heading" class="text-lg font-semibold">
            Frequently asked questions
        </h2>

        <ul class="space-y-2">
            <li v-for="article in articles" :key="article.id">
                <Link
                    :href="show.url({ organisation, slug: article.slug })"
                    class="text-sm underline-offset-4 hover:underline"
                >
                    {{ article.title }}
                </Link>
            </li>
        </ul>
    </section>
</template>
