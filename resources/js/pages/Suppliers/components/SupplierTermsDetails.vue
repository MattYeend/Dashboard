<script setup lang="ts">
import type { Supplier } from '@/types';

defineProps<{
    supplier: Supplier;
}>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Terms</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-400">VAT number</dt>
                <dd class="text-sm">{{ supplier.vat_number ?? '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Company number</dt>
                <dd class="text-sm">
                    {{ supplier.registration_number ?? '-' }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Our account reference</dt>
                <dd class="text-sm">{{ supplier.account_reference ?? '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Payment terms (days)</dt>
                <dd class="text-sm">
                    {{ supplier.payment_terms_days ?? '-' }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Currency</dt>
                <dd class="text-sm">{{ supplier.currency ?? '-' }}</dd>
            </div>
        </dl>
    </div>
</template>
