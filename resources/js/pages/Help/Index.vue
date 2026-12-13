<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PublicLayout from '@/layouts/PublicLayout.vue';
import HelpCategoryList from '@/pages/Help/components/HelpCategoryList.vue';
import HelpFaqList from '@/pages/Help/components/HelpFaqList.vue';
import HelpSearchForm from '@/pages/Help/components/HelpSearchForm.vue';
import type {
    HelpArticleSummary,
    HelpCategory,
    HelpOrganisation,
} from '@/types';

defineOptions({ layout: PublicLayout });

defineProps<{
    organisation: HelpOrganisation;
    categories: HelpCategory[];
    faqs: HelpArticleSummary[];
}>();
</script>

<template>
    <Head title="Help centre" />

    <div class="space-y-8">
        <div class="space-y-4">
            <h1 class="text-2xl font-semibold">How can we help?</h1>
            <HelpSearchForm :organisation="organisation.slug" />
        </div>

        <HelpFaqList :organisation="organisation.slug" :articles="faqs" />

        <HelpCategoryList
            :organisation="organisation.slug"
            :categories="categories"
        />

        <p
            v-if="faqs.length === 0 && categories.length === 0"
            class="text-sm text-muted-foreground"
        >
            There are no articles yet.
        </p>
    </div>
</template>
