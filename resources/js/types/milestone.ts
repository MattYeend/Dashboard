export interface Milestone {
    id: number;
    organisation_id: number;
    project_id: number;
    title: string;
    description: string | null;
    due_date: string;
    completed_at: string | null;
    position: number | null;
    meta: Record<string, unknown> | null;
    created_by: number | null;
    updated_by: number | null;
    deleted_by: number | null;
    restored_by: number | null;
    restored_at: string | null;
    created_at: string;
    updated_at: string;
    deleted_at: string | null;
    project?: { id: number; name: string } | null;
    creator?: { name: string };
    updater?: { name: string };
    deleter?: { name: string };
    restorer?: { name: string };
}
