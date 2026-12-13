<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { index as helpIndex } from '@/routes/help';
import type { HelpOrganisation } from '@/types';

const page = usePage<{ organisation: HelpOrganisation }>();

const organisation = computed(() => page.props.organisation);
</script>

<template>
    <Head v-if="organisation.noindex">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <div class="min-h-screen">
        <header class="border-b">
            <div
                class="mx-auto flex max-w-4xl items-center justify-between gap-4 px-4 py-4 sm:px-6 lg:px-8"
            >
                <Link
                    :href="helpIndex.url({ organisation: organisation.slug })"
                    class="text-lg font-semibold"
                >
                    {{ organisation.name }} Help Centre
                </Link>
            </div>
        </header>

        <main class="mx-auto max-w-4xl px-4 py-8 sm:px-6 lg:px-8">
            <slot />
        </main>
    </div>
</template>
