<script setup lang="ts">
import type { InertiaFormProps } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { computed, defineAsyncComponent } from 'vue';
import { Button } from '@/components/ui/button';
import PostCategoriesForm from '@/pages/Posts/components/PostCategoriesForm.vue';
const PostDetailsForm = defineAsyncComponent(
    () => import('@/pages/Posts/components/PostDetailsForm.vue'),
);
import PostImageForm from '@/pages/Posts/components/PostImageForm.vue';
import PostTagsForm from '@/pages/Posts/components/PostTagsForm.vue';
import PostVisibilityForm from '@/pages/Posts/components/PostVisibilityForm.vue';
import { index as postsIndex } from '@/routes/posts';
import type { KnowledgeBaseVisibility } from '@/types';
import type { PostFormData } from '@/types/forms';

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
    isEditing: boolean;
    processing: boolean;
    canPublish: boolean;
    errors: Partial<InertiaFormProps<PostFormData>['errors']>;
    categories: CategoryOption[];
    tags: TagOption[];
    existingImage?: string | null;
}

const props = defineProps<Props>();
defineEmits<{ submit: []; 'update:file': [File | null] }>();

const title = defineModel<string>('title', { required: true });
const description = defineModel<string>('description', { required: true });
const categoryIds = defineModel<number[]>('categoryIds', { required: true });
const tagIds = defineModel<number[]>('tagIds', { required: true });
const visibility = defineModel<KnowledgeBaseVisibility>('visibility', {
    required: true,
});
const isFaq = defineModel<boolean>('isFaq', { required: true });

const visibilityValue = computed({
    get: () => ({ visibility: visibility.value, is_faq: isFaq.value }),
    set: (value) => {
        visibility.value = value.visibility;
        isFaq.value = value.is_faq;
    },
});

const internalCategoryNames = computed(() =>
    props.categories
        .filter(
            (category) =>
                categoryIds.value.includes(category.id) &&
                category.visibility !== 'public',
        )
        .map((category) => category.name),
);
</script>

<template>
    <form class="space-y-6" @submit.prevent="$emit('submit')">
        <PostDetailsForm
            v-model:title="title"
            v-model:description="description"
            :errors="errors"
        />

        <PostImageForm
            :existing-image="existingImage"
            :errors="errors"
            @update:file="$emit('update:file', $event)"
        />

        <PostCategoriesForm
            v-model:category-ids="categoryIds"
            :categories="categories"
            :errors="errors"
        />

        <PostTagsForm v-model:tag-ids="tagIds" :tags="tags" :errors="errors" />

        <PostVisibilityForm
            v-model="visibilityValue"
            :can-publish="canPublish"
            :internal-category-names="internalCategoryNames"
            :errors="errors"
        />

        <div class="flex justify-end space-x-3">
            <Button as-child variant="outline">
                <Link :href="postsIndex.url()">Cancel</Link>
            </Button>
            <Button type="submit" :disabled="processing">
                {{ isEditing ? 'Update Post' : 'Create Post' }}
            </Button>
        </div>
    </form>
</template>
