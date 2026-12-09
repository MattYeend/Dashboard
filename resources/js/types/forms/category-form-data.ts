import type { KnowledgeBaseVisibility } from '../post';

export interface CategoryFormData {
    parent_id: number | null;
    name: string;
    slug: string;
    description: string;
    visibility: KnowledgeBaseVisibility;
}
