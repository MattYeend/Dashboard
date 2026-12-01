export interface ProjectFormData {
    name: string;
    description: string | null;
    owner_id: number | null;
    company_id: number | null;
    start_date: string | null;
    due_date: string | null;
    budget_hours: string | null;
}
