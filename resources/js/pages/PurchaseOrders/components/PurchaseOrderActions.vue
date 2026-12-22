<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

import { Button } from '@/components/ui/button';

const props = defineProps<{
    purchaseOrderId: number;
    canSend: boolean;
    canCancel: boolean;
}>();

const processing = ref(false);
const errors = ref<string[]>([]);

const submit = (action: 'send' | 'cancel', question: string): void => {
    if (processing.value || !window.confirm(question)) {
        return;
    }

    processing.value = true;
    errors.value = [];

    router.post(
        `/purchase-orders/${props.purchaseOrderId}/${action}`,
        {},
        {
            preserveScroll: true,
            onError: (response) => {
                errors.value = Object.values(response);
            },
            onFinish: () => {
                processing.value = false;
            },
        },
    );
};
</script>

<template>
    <div class="space-y-2">
        <div class="flex flex-wrap gap-2">
            <Button
                v-if="canSend"
                type="button"
                :disabled="processing"
                @click="
                    submit('send', 'Send this purchase order to the supplier?')
                "
            >
                Send to supplier
            </Button>
            <Button
                v-if="canCancel"
                type="button"
                variant="outline"
                :disabled="processing"
                @click="
                    submit(
                        'cancel',
                        'Cancel this purchase order? This cannot be undone.',
                    )
                "
            >
                Cancel order
            </Button>
        </div>

        <p
            v-for="error in errors"
            :key="error"
            role="alert"
            class="text-sm text-red-600"
        >
            {{ error }}
        </p>
    </div>
</template>
