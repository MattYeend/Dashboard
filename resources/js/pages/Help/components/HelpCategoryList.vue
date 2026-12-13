<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { show } from '@/routes/help';
import type { HelpCategory } from '@/types';

defineProps<{
    organisation: string;
    categories: HelpCategory[];
}>();
</script>

<template>
    <section v-if="categories.length > 0" class="space-y-6">
        <h2 class="text-lg font-semibold">Browse by category</h2>

        <div
            v-for="category in categories"
            :key="category.id"
            class="space-y-2"
        >
            <h3 class="text-base font-medium">{{ category.name }}</h3>

            <ul class="space-y-1">
                <li v-for="article in category.posts" :key="article.id">
                    <Link
                        :href="show.url({ organisation, slug: article.slug })"
                        class="text-sm underline-offset-4 hover:underline"
                    >
                        {{ article.title }}
                    </Link>
                </li>
            </ul>
        </div>
    </section>
</template>
