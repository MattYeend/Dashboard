<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ContractForm from '@/pages/Contracts/components/ContractForm.vue';
import { show, update } from '@/routes/contracts';
import type { Contract } from '@/types';
import type { ContractFormOptions } from '@/types/forms';

const props = defineProps<ContractFormOptions & { contract: Contract }>();
</script>

<template>
    <Head :title="`Edit ${contract.contract_number}`" />

    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold">Edit contract</h1>

            <ContractForm
                :contract="contract"
                :options="props"
                :submit-url="update.url(contract.id)"
                submit-label="Save changes"
                :cancel-href="show.url(contract.id)"
            />
        </div>
    </div>
</template>
