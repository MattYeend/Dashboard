<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { formatDate } from '@/lib/formatters';
import HelpArticleBody from '@/pages/Help/components/HelpArticleBody.vue';
import HelpArticleFeedback from '@/pages/Help/components/HelpArticleFeedback.vue';
import HelpSearchForm from '@/pages/Help/components/HelpSearchForm.vue';
import { index as helpIndex } from '@/routes/help';
import type { HelpArticle, HelpOrganisation } from '@/types';

defineOptions({ layout: PublicLayout });

defineProps<{
    organisation: HelpOrganisation;
    article: HelpArticle;
}>();
</script>

<template>
    <Head :title="article.title" />

    <article class="space-y-6">
        <Link
            :href="helpIndex.url({ organisation: organisation.slug })"
            class="text-sm underline-offset-4 hover:underline"
        >
            Back to help centre
        </Link>

        <HelpSearchForm :organisation="organisation.slug" />

        <header class="space-y-1">
            <h1 class="text-2xl font-semibold">{{ article.title }}</h1>
            <p
                v-if="article.published_at"
                class="text-sm text-muted-foreground"
            >
                Published {{ formatDate(article.published_at) }}
            </p>
        </header>

        <HelpArticleBody :body="article.body" />

        <HelpArticleFeedback
            :organisation="organisation.slug"
            :slug="article.slug"
        />
    </article>
</template>
