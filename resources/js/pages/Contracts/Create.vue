<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ContractForm from '@/pages/Contracts/components/ContractForm.vue';
import { index, store } from '@/routes/contracts';
import type { ContractFormOptions } from '@/types/forms';

const props = defineProps<ContractFormOptions>();
</script>

<template>
    <Head title="Create contract" />

    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold">Create contract</h1>

            <ContractForm
                :options="props"
                :submit-url="store.url()"
                submit-label="Create contract"
                :cancel-href="index.url()"
            />
        </div>
    </div>
</template>
