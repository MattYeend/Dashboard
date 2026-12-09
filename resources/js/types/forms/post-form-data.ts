import type { KnowledgeBaseVisibility } from '../post';

export interface PostFormData {
    title: string;
    description: string;
    image: File | null;
    category_ids: number[];
    tag_ids: number[];
    visibility: KnowledgeBaseVisibility;
    is_faq: boolean;
}
