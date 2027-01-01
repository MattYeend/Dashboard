<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import { contractableOptions } from '@/routes/contracts';
import type { ContractFormData, SelectOption } from '@/types/forms';

const props = defineProps<{
    errors: Partial<Record<keyof ContractFormData, string>>;
    contractableTypes: SelectOption[];
}>();

const form = defineModel<ContractFormData>({ required: true });

const options = ref<SelectOption[]>([]);
const loading = ref(false);
const loadError = ref('');
let requestToken = 0;

async function loadOptions(type: string): Promise<void> {
    const token = ++requestToken;
    options.value = [];
    loadError.value = '';
    loading.value = false;

    // Only allow-listed keys are ever placed in the URL.
    if (!props.contractableTypes.some((item) => item.value === type)) {
        return;
    }

    loading.value = true;

    try {
        const response = await fetch(contractableOptions.url(type), {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error('Request failed');
        }

        const data = (await response.json()) as SelectOption[];

        if (token === requestToken) {
            options.value = data;
        }
    } catch {
        if (token === requestToken) {
            loadError.value = 'The list could not be loaded.';
        }
    } finally {
        if (token === requestToken) {
            loading.value = false;
        }
    }
}

watch(
    () => form.value.contractable_type,
    (type) => {
        form.value.contractable_id = '';
        void loadOptions(type);
    },
);

onMounted(() => {
    void loadOptions(form.value.contractable_type);
});
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="grid gap-2">
            <Label for="contractable_type">Party type</Label>
            <select
                id="contractable_type"
                v-model="form.contractable_type"
                class="h-9 rounded-md border border-input px-3 text-sm"
                required
            >
                <option value="" disabled>Select a type</option>
                <option
                    v-for="type in contractableTypes"
                    :key="type.value"
                    :value="type.value"
                >
                    {{ type.label }}
                </option>
            </select>
            <InputError :message="errors.contractable_type" />
        </div>

        <div class="grid gap-2">
            <Label for="contractable_id">Company or supplier</Label>
            <select
                id="contractable_id"
                v-model="form.contractable_id"
                class="h-9 rounded-md border border-input px-3 text-sm"
                :disabled="loading || options.length === 0"
                required
            >
                <option value="" disabled>
                    {{ loading ? 'Loading…' : 'Select a party' }}
                </option>
                <option
                    v-for="option in options"
                    :key="option.value"
                    :value="String(option.value)"
                >
                    {{ option.label }}
                </option>
            </select>
            <InputError :message="errors.contractable_id || loadError" />
        </div>
    </div>
</template>
