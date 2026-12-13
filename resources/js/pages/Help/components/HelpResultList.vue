<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Pagination from '@/components/table/Pagination.vue';
import { show } from '@/routes/help';
import type { HelpArticleSummary, HelpPaginated } from '@/types';

defineProps<{
    organisation: string;
    results: HelpPaginated<HelpArticleSummary>;
}>();
</script>

<template>
    <section class="space-y-4">
        <p
            v-if="results.data.length === 0"
            class="text-sm text-muted-foreground"
        >
            No articles matched your search.
        </p>

        <ul v-else class="space-y-2">
            <li v-for="article in results.data" :key="article.id">
                <Link
                    :href="show.url({ organisation, slug: article.slug })"
                    class="text-sm underline-offset-4 hover:underline"
                >
                    {{ article.title }}
                </Link>
            </li>
        </ul>

        <Pagination
            v-if="results.meta.last_page > 1"
            :meta="results.meta"
            :links="results.links"
            resource-label="articles"
        />
    </section>
</template>
