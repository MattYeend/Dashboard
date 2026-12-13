<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import TicketArticles from '@/pages/Tickets/components/TicketArticles.vue';
import TicketArticleSuggestions from '@/pages/Tickets/components/TicketArticleSuggestions.vue';
import TicketAssignmentDetails from '@/pages/Tickets/components/TicketAssignmentDetails.vue';
import TicketAuditDetails from '@/pages/Tickets/components/TicketAuditDetails.vue';
import TicketBasicDetails from '@/pages/Tickets/components/TicketBasicDetails.vue';
import TicketComments from '@/pages/Tickets/components/TicketComments.vue';
import TicketLabels from '@/pages/Tickets/components/TicketLabels.vue';
import TicketPriorityDetails from '@/pages/Tickets/components/TicketPriorityDetails.vue';
import TicketStatusDetails from '@/pages/Tickets/components/TicketStatusDetails.vue';
import {
    edit as ticketsEdit,
    destroy as ticketsDestroy,
    resolve as ticketsResolve,
    unresolve as ticketsUnresolve,
    index as ticketsIndex,
} from '@/routes/tickets';
import type { PermissionsMeta, Ticket } from '@/types';

interface Props {
    ticket: Ticket;
    permissions_meta: PermissionsMeta;
    can_link_articles: boolean;
    organisation_slug: string | null;
}

const props = defineProps<Props>();

const deleteDialogOpen = ref(false);
const deleteProcessing = ref(false);
const resolveProcessing = ref(false);
const unresolveProcessing = ref(false);

function requestDestroy(): void {
    deleteDialogOpen.value = true;
}

function destroy(): void {
    deleteProcessing.value = true;

    router.delete(ticketsDestroy.url(props.ticket.id), {
        onFinish: () => {
            deleteProcessing.value = false;
            deleteDialogOpen.value = false;
        },
    });
}

function resolve(): void {
    resolveProcessing.value = true;

    router.post(
        ticketsResolve.url(props.ticket.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                resolveProcessing.value = false;
            },
        },
    );
}

function unresolve(): void {
    unresolveProcessing.value = true;

    router.post(
        ticketsUnresolve.url(props.ticket.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                unresolveProcessing.value = false;
            },
        },
    );
}
</script>

<template>
    <div class="py-6">
        <div class="mx-auto px-4 sm:px-6 lg:px-8">
            <div
                class="mb-6 flex flex-wrap items-center justify-between gap-4 border-b pb-4"
            >
                <h1 class="text-2xl font-semibold text-gray-300">
                    {{ ticket.title }}
                </h1>
                <div class="ml-auto flex flex-wrap gap-2">
                    <Button as-child variant="outline">
                        <Link :href="ticketsIndex.url()">Back</Link>
                    </Button>
                    <Button
                        v-if="!ticket.resolved_at"
                        variant="outline"
                        type="button"
                        :disabled="resolveProcessing"
                        @click="resolve"
                    >
                        Mark as resolved
                    </Button>
                    <Button
                        v-else
                        variant="outline"
                        type="button"
                        :disabled="unresolveProcessing"
                        @click="unresolve"
                    >
                        Mark as unresolved
                    </Button>
                    <Button as-child>
                        <Link :href="ticketsEdit.url(props.ticket.id)"
                            >Edit</Link
                        >
                    </Button>
                    <button
                        type="button"
                        class="inline-flex items-center rounded-md px-4 py-2 text-sm font-medium text-red-600"
                        @click="requestDestroy"
                    >
                        Delete
                    </button>
                </div>
            </div>

            <div class="space-y-6">
                <TicketBasicDetails :ticket="ticket" />
                <TicketStatusDetails :ticket="ticket" />
                <TicketPriorityDetails :ticket="ticket" />
                <TicketAssignmentDetails :ticket="ticket" />
                <TicketLabels :ticket="ticket" />
                <TicketArticles
                    :ticket-id="ticket.id"
                    :articles="ticket.articles ?? []"
                    :can-link="can_link_articles"
                    :organisation-slug="organisation_slug"
                />
                <TicketArticleSuggestions
                    v-if="can_link_articles"
                    :ticket-id="ticket.id"
                />
                <TicketComments :ticket="ticket" />
                <TicketAuditDetails :ticket="ticket" />
            </div>
        </div>

        <ConfirmDialog
            v-model:open="deleteDialogOpen"
            title="Delete ticket"
            description="This ticket will be moved to trash."
            confirm-label="Delete"
            :processing="deleteProcessing"
            @confirm="destroy"
        />
    </div>
</template>
