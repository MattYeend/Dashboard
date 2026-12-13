<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PublicLayout from '@/layouts/PublicLayout.vue';
import HelpResultList from '@/pages/Help/components/HelpResultList.vue';
import HelpSearchForm from '@/pages/Help/components/HelpSearchForm.vue';
import { index as helpIndex } from '@/routes/help';
import type {
    HelpArticleSummary,
    HelpOrganisation,
    HelpPaginated,
} from '@/types';

defineOptions({ layout: PublicLayout });

defineProps<{
    organisation: HelpOrganisation;
    term: string;
    results: HelpPaginated<HelpArticleSummary>;
}>();
</script>

<template>
    <Head title="Search" />

    <div class="space-y-6">
        <Link
            :href="helpIndex.url({ organisation: organisation.slug })"
            class="text-sm underline-offset-4 hover:underline"
        >
            Back to help centre
        </Link>

        <HelpSearchForm :organisation="organisation.slug" :term="term" />

        <h1 class="text-xl font-semibold">Results for "{{ term }}"</h1>

        <HelpResultList
            :organisation="organisation.slug"
            :results="results"
        />
    </div>
</template>