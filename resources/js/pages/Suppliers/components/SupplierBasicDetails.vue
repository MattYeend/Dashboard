<script setup lang="ts">
import type { Supplier } from '@/types';

defineProps<{
    supplier: Supplier;
}>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <h2 class="mb-4 text-sm font-medium text-gray-400">Basic details</h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-400">Supplier number</dt>
                <dd class="text-sm">{{ supplier.supplier_number }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Name</dt>
                <dd class="text-sm">{{ supplier.name }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Email</dt>
                <dd class="text-sm">{{ supplier.email ?? '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Phone</dt>
                <dd class="text-sm">{{ supplier.phone ?? '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Website</dt>
                <dd class="text-sm">{{ supplier.website ?? '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Account manager</dt>
                <dd class="text-sm">
                    {{ supplier.accountManager?.name ?? '-' }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Active</dt>
                <dd class="text-sm">{{ supplier.is_active ? 'Yes' : 'No' }}</dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs text-gray-400">Notes</dt>
                <dd class="text-sm whitespace-pre-line">
                    {{ supplier.notes ?? '-' }}
                </dd>
            </div>
        </dl>
    </div>
</template>
