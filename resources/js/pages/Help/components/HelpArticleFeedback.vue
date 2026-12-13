<script setup lang="ts">
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { feedback } from '@/routes/help';

type Status = 'idle' | 'sending' | 'done' | 'limited' | 'failed';

const props = defineProps<{
    organisation: string;
    slug: string;
}>();

const status = ref<Status>('idle');

function xsrfToken(): string {
    const cookie = document.cookie
        .split('; ')
        .find((row) => row.startsWith('XSRF-TOKEN='));

    return cookie
        ? decodeURIComponent(cookie.slice('XSRF-TOKEN='.length))
        : '';
}

async function vote(helpful: boolean): Promise<void> {
    status.value = 'sending';

    try {
        const response = await fetch(
            feedback.url({
                organisation: props.organisation,
                slug: props.slug,
            }),
            {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': xsrfToken(),
                },
                credentials: 'same-origin',
                body: JSON.stringify({ helpful }),
            },
        );

        if (response.status === 429) {
            status.value = 'limited';

            return;
        }

        status.value = response.ok ? 'done' : 'failed';
    } catch {
        status.value = 'failed';
    }
}
</script>

<template>
    <section class="space-y-3 border-t pt-6">
        <h2 class="text-base font-semibold">Was this article helpful?</h2>

        <p v-if="status === 'done'" class="text-sm">
            Thank you for your feedback.
        </p>

        <div v-else class="flex gap-2">
            <Button
                type="button"
                variant="outline"
                :disabled="status === 'sending'"
                @click="vote(true)"
            >
                Yes
            </Button>
            <Button
                type="button"
                variant="outline"
                :disabled="status === 'sending'"
                @click="vote(false)"
            >
                No
            </Button>
        </div>

        <p v-if="status === 'limited'" class="text-sm text-destructive">
            Too many votes. Please try again in a minute.
        </p>
        <p v-else-if="status === 'failed'" class="text-sm text-destructive">
            Your feedback could not be sent. Please try again.
        </p>
    </section>
</template>