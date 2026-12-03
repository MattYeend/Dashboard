export interface Timesheet {
    id: number;
    user_id: number;
    week_start: string;
    week_end: string;
    total_minutes: number;
    total_hours: number;
    submitted_at: string | null;
    approved_at: string | null;
    approved_by: number | null;
    rejected_at: string | null;
    rejection_reason: string | null;
    status_id: number | null;
    meta: Record<string, unknown> | null;
    created_by: number | null;
    updated_by: number | null;
    deleted_by: number | null;
    restored_by: number | null;
    restored_at: string | null;
    created_at: string;
    updated_at: string;
    deleted_at: string | null;
    user?: { id: number; name: string } | null;
    approver?: { id: number; name: string } | null;
    status?: {
        id: number;
        title: string;
        system_key: string | null;
        background_colour: string | null;
        text_colour: string | null;
    } | null;
    creator?: { name: string } | null;
    updater?: { name: string } | null;
    deleter?: { name: string } | null;
    restorer?: { name: string } | null;
}
