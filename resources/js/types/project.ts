export interface Project {
    id: number;
    organisation_id: number;
    code: string;
    name: string;
    description: string | null;
    owner_id: number;
    company_id: number | null;
    start_date: string | null;
    due_date: string | null;
    completed_at: string | null;
    budget_hours: string | null;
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
    owner?: { id: number; name: string } | null;
    company?: { id: number; name: string } | null;
    status?: {
        id: number;
        title: string;
        system_key: string | null;
        background_colour: string | null;
        text_colour: string | null;
    } | null;
    creator?: { name: string };
    updater?: { name: string };
    deleter?: { name: string };
    restorer?: { name: string };
}
