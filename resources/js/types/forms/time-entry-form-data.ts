export interface TimeEntryFormData {
    timeable_type: string;
    timeable_id: string;
    entry_date: string;
    duration_minutes: string;
    description: string;
    is_billable: boolean;
}
