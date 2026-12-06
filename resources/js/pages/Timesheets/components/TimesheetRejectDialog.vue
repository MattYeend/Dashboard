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
import { reject } from '@/routes/timesheets';
import type { TimesheetRejectFormData } from '@/types/forms';

const props = defineProps<{
    timesheetId: number;
}>();

const open = defineModel<boolean>('open', { required: true });

const form = useForm<TimesheetRejectFormData>({
    rejection_reason: '',
});

function rejectTimesheet(): void {
    form.post(reject.url(props.timesheetId), {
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
                <DialogTitle>Reject timesheet</DialogTitle>
                <DialogDescription>
                    The owner will see this reason and can correct and resubmit.
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-4" @submit.prevent="rejectTimesheet">
                <div>
                    <Label for="rejection_reason">
                        Reason <span class="text-destructive">*</span>
                    </Label>
                    <Textarea
                        id="rejection_reason"
                        v-model="form.rejection_reason"
                        maxlength="2000"
                        required
                        class="mt-1"
                    />
                    <InputError :message="form.errors.rejection_reason" />
                    <InputError
                        :message="
                            (form.errors as Record<string, string>).timesheet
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
