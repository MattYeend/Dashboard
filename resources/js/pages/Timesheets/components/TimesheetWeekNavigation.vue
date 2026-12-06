<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/formatters';
import { week } from '@/routes/timesheets';

defineProps<{
    weekStart: string;
    previousWeek: string;
    nextWeek: string;
}>();
</script>

<template>
    <div
        class="flex flex-wrap items-center justify-between gap-4 border-b pb-4"
    >
        <h1 class="text-2xl font-semibold text-gray-300">
            Week of {{ formatDate(weekStart) }}
        </h1>

        <nav class="flex flex-wrap gap-2" aria-label="Week navigation">
            <Button as-child variant="outline">
                <Link :href="week.url(previousWeek)">Previous week</Link>
            </Button>
            <Button as-child variant="outline">
                <Link :href="week.url()">This week</Link>
            </Button>
            <Button as-child variant="outline">
                <Link :href="week.url(nextWeek)">Next week</Link>
            </Button>
        </nav>
    </div>
</template>
