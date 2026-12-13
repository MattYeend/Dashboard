<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { search } from '@/routes/help';

const props = defineProps<{
    organisation: string;
    term?: string;
}>();

const form = useForm({
    q: props.term ?? '',
});

function submit(): void {
    form.get(search.url({ organisation: props.organisation }));
}
</script>

<template>
    <form class="space-y-2" role="search" @submit.prevent="submit">
        <label class="sr-only" for="help-search">Search articles</label>

        <div class="flex gap-2">
            <input
                id="help-search"
                v-model="form.q"
                type="search"
                minlength="2"
                maxlength="100"
                required
                placeholder="Search the help centre"
                class="w-full rounded-md border px-3 py-2 text-sm"
            />
            <Button type="submit" :disabled="form.processing">Search</Button>
        </div>

        <p v-if="form.errors.q" class="text-sm text-destructive">
            {{ form.errors.q }}
        </p>
    </form>
</template>
