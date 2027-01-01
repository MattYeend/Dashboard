import type { SelectOption } from './quote-form-data';

export interface ContractFormData {
    contractable_type: string;
    contractable_id: string;
    title: string;
    description: string;
    owner_id: string;
    start_date: string;
    end_date: string;
    renewal_date: string;
    notice_period_days: string;
    auto_renews: boolean;
    renewal_term_months: string;
    value: string;
    currency: string;
    billing_frequency: string;
    signed_at: string;
}

export interface ContractFormOptions {
    contractableTypes: SelectOption[];
    ownerOptions: SelectOption[];
    billingFrequencies: Record<string, string>;
    currencies: string[];
}
