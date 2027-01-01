<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { nullIfBlank, numberOrNull } from '@/lib/forms';
import type { Contract } from '@/types';
import type { ContractFormData, ContractFormOptions } from '@/types/forms';
import ContractBasicDetailsForm from './ContractBasicDetailsForm.vue';
import ContractDatesForm from './ContractDatesForm.vue';
import ContractPartyForm from './ContractPartyForm.vue';
import ContractRenewalForm from './ContractRenewalForm.vue';
import ContractValueForm from './ContractValueForm.vue';

const props = defineProps<{
    contract?: Contract;
    options: ContractFormOptions;
    submitUrl: string;
    submitLabel: string;
    cancelHref: string;
}>();

const form = useForm<ContractFormData>({
    contractable_type: props.contract?.contractable_type_key ?? '',
    contractable_id: String(props.contract?.contractable_id ?? ''),
    title: props.contract?.title ?? '',
    description: props.contract?.description ?? '',
    owner_id: String(props.contract?.owner_id ?? ''),
    start_date: props.contract?.start_date ?? '',
    end_date: props.contract?.end_date ?? '',
    renewal_date: props.contract?.renewal_date ?? '',
    notice_period_days: String(props.contract?.notice_period_days ?? ''),
    auto_renews: props.contract?.auto_renews ?? false,
    renewal_term_months: String(props.contract?.renewal_term_months ?? ''),
    value: props.contract?.value ?? '',
    currency: props.contract?.currency ?? 'GBP',
    billing_frequency: props.contract?.billing_frequency ?? '',
    signed_at: props.contract?.signed_at ?? '',
});

form.transform((data) => {
    const noticePeriodDays = numberOrNull(data.notice_period_days);

    return {
        ...data,
        contractable_id: numberOrNull(data.contractable_id),
        description: nullIfBlank(data.description),
        owner_id: numberOrNull(data.owner_id),
        end_date: nullIfBlank(data.end_date),
        renewal_date: nullIfBlank(data.renewal_date),
        // On create, omitting the key lets the server apply the default.
        notice_period_days: props.contract
            ? noticePeriodDays
            : (noticePeriodDays ?? undefined),
        renewal_term_months: numberOrNull(data.renewal_term_months),
        // Number inputs can emit numbers. Money is sent as a string.
        value: data.value === '' ? null : String(data.value),
        billing_frequency: nullIfBlank(data.billing_frequency),
        signed_at: nullIfBlank(data.signed_at),
    };
});

function submit(): void {
    if (props.contract) {
        form.put(props.submitUrl);

        return;
    }

    form.post(props.submitUrl);
}
</script>

<template>
    <form class="grid gap-8" @submit.prevent="submit">
        <section class="grid gap-4">
            <h2 class="text-lg font-semibold">Party</h2>
            <ContractPartyForm
                :model-value="form"
                :errors="form.errors"
                :contractable-types="options.contractableTypes"
            />
        </section>

        <section class="grid gap-4">
            <h2 class="text-lg font-semibold">Basic details</h2>
            <ContractBasicDetailsForm
                :model-value="form"
                :errors="form.errors"
                :owner-options="options.ownerOptions"
            />
        </section>

        <section class="grid gap-4">
            <h2 class="text-lg font-semibold">Dates</h2>
            <ContractDatesForm :model-value="form" :errors="form.errors" />
        </section>

        <section class="grid gap-4">
            <h2 class="text-lg font-semibold">Renewal</h2>
            <ContractRenewalForm :model-value="form" :errors="form.errors" />
        </section>

        <section class="grid gap-4">
            <h2 class="text-lg font-semibold">Value</h2>
            <ContractValueForm
                :model-value="form"
                :errors="form.errors"
                :billing-frequencies="options.billingFrequencies"
                :currencies="options.currencies"
            />
        </section>

        <div class="flex items-center gap-3">
            <Button type="submit" :disabled="form.processing">
                {{ submitLabel }}
            </Button>
            <Button as-child variant="outline">
                <Link :href="cancelHref">Cancel</Link>
            </Button>
        </div>
    </form>
</template>
