<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { reject } from '@/routes/expenses';
import type { ExpenseRejectFormData } from '@/types/forms';

const props = defineProps<{
    expenseId: number;
}>();

const open = defineModel<boolean>('open', { required: true });

const form = useForm<ExpenseRejectFormData>({
    reason: '',
});

function rejectExpense(): void {
    form.post(reject.url(props.expenseId), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            open.value = false;
        },
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Reject expense</DialogTitle>
                <DialogDescription>
                    The claimant will see this reason and can correct and
                    resubmit.
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-4" @submit.prevent="rejectExpense">
                <div>
                    <Label for="reason">
                        Reason <span class="text-destructive">*</span>
                    </Label>
                    <Textarea
                        id="reason"
                        v-model="form.reason"
                        minlength="3"
                        maxlength="2000"
                        required
                        class="mt-1"
                    />
                    <InputError :message="form.errors.reason" />
                    <InputError
                        :message="
                            (form.errors as Record<string, string>).expense
                        "
                    />
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                    >
                        Cancel
                    </Button>
                    <Button
                        type="submit"
                        variant="destructive"
                        :disabled="form.processing"
                    >
                        Reject
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
