<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import PostForm from '@/pages/Posts/components/PostForm.vue';
import { update as postsUpdate } from '@/routes/posts';
import type { KnowledgeBaseVisibility, Post } from '@/types';

interface CategoryOption {
    id: number;
    name: string;
    visibility: KnowledgeBaseVisibility;
}

interface TagOption {
    id: number;
    name: string;
}

interface Props {
    post: Post;
    categories: CategoryOption[];
    tags: TagOption[];
    can_publish: boolean;
}

const props = defineProps<Props>();

const form = useForm({
    title: props.post.title,
    description: props.post.description,
    image: null as File | null,
    category_ids: props.post.categories?.map((category) => category.id) ?? [],
    tag_ids: props.post.tags?.map((tag) => tag.id) ?? [],
    visibility: props.post.visibility,
    is_faq: props.post.is_faq,
});

function onFileChange(file: File | null): void {
    form.image = file;
}

function submit(): void {
    form.put(postsUpdate.url(props.post.id));
}
</script>

<template>
    <div class="py-6">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <h1 class="mb-6 text-2xl font-semibold">Edit Post</h1>

            <PostForm
                v-model:title="form.title"
                v-model:description="form.description"
                v-model:category-ids="form.category_ids"
                v-model:tag-ids="form.tag_ids"
                v-model:visibility="form.visibility"
                v-model:is-faq="form.is_faq"
                :categories="categories"
                :tags="tags"
                :can-publish="can_publish"
                :existing-image="post.image"
                :is-editing="true"
                :processing="form.processing"
                :errors="form.errors"
                @submit="submit"
                @update:file="onFileChange"
            />
        </div>
    </div>
</template>
