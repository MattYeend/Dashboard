import type { Comment } from './comment';

export type KnowledgeBaseVisibility = 'public' | 'internal';

export interface ArticleSuggestion {
    id: number;
    title: string;
    slug: string | null;
    visibility: KnowledgeBaseVisibility;
    is_faq: boolean;
}

export interface Post {
    id: number;
    organisation_id: number;
    title: string;
    description: string;
    image: string | null;
    meta: Record<string, unknown> | null;
    visibility: KnowledgeBaseVisibility;
    is_faq: boolean;
    slug: string | null;
    published_at: string | null;
    helpful_count: number;
    unhelpful_count: number;
    created_by: number | null;
    updated_by: number | null;
    deleted_by: number | null;
    restored_by: number | null;
    restored_at: string | null;
    created_at: string;
    updated_at: string;
    deleted_at: string | null;
    categories?: { id: number; name: string }[];
    tags?: { id: number; name: string }[];
    likes_count?: number;
    liked_by_user?: boolean;
    comments?: Comment[];
    comments_count?: number;
    creator?: { name: string };
    updater?: { name: string };
    deleter?: { name: string };
    restorer?: { name: string };
}
