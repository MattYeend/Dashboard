import type { Pagination, PaginationLink } from '@/types';

export interface HelpOrganisation {
    name: string;
    slug: string;
    noindex: boolean;
}

export interface HelpArticleSummary {
    id: number;
    title: string;
    slug: string;
    is_faq: boolean;
}

export interface HelpArticle {
    title: string;
    slug: string;
    body: string;
    published_at: string | null;
}

export interface HelpCategory {
    id: number;
    name: string;
    posts: HelpArticleSummary[];
}

export interface HelpPaginated<T> {
    data: T[];
    links: PaginationLink[];
    meta: Pagination;
}
