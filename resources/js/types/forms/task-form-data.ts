export interface TaskFormData {
    title: string;
    description: string | null;
    due_date: string | null;
    assigned_date: string | null;
    assigned_to: number | null;
    status_id: number | null;
    project_id: number | null;
    milestone_id: number | null;
    tag_ids: number[];
}
