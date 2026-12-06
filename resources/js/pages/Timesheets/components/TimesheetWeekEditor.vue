<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { parseDuration, toWeekFormRows } from '@/lib/timesheets';
import { save } from '@/routes/timesheets/week';
import type { TimeEntryWorkItemKey, TimeEntryWorkItemType } from '@/types';
import type {
    TimesheetWeekFormData,
    TimesheetWeekGridData,
} from '@/types/forms';
import TimesheetAddRow from './TimesheetAddRow.vue';
import TimesheetGrid from './TimesheetGrid.vue';

const props = defineProps<{
    weekStart: string;
    grid: TimesheetWeekGridData;
    workItemTypes: TimeEntryWorkItemType[];
    editable: boolean;
}>();

const emit = defineEmits<{
    dirty: [value: boolean];
}>();

const form = useForm<TimesheetWeekFormData>({
    rows: toWeekFormRows(props.grid.rows),
});

const hasInvalidCell = computed(() =>
    form.rows.some((row) =>
        Object.values(row.cells).some((cell) => parseDuration(cell) === null),
    ),
);

// Errors arrive keyed by field path, so list each message once.
const errorMessages = computed(() => [
    ...new Set(Object.values(form.errors as Record<string, string>)),
]);

watch(
    () => form.isDirty,
    (value) => emit('dirty', value),
    { immediate: true },
);

function reload(): void {
    form.rows = toWeekFormRows(props.grid.rows);
    form.defaults();
}

// Reload when the saved data changes. After a failed save the data is the
// same, so what the user typed is kept.
watch(() => JSON.stringify(props.grid.rows), reload);

function addRow(type: TimeEntryWorkItemKey, id: number, label: string): void {
    if (form.rows.some((row) => row.type === type && row.id === id)) {
        return;
    }

    form.rows.push({
        type,
        id,
        label,
        cells: Object.fromEntries(props.grid.days.map((day) => [day, ''])),
        multiple_entry_dates: [],
    });
}

function saveWeek(): void {
    if (hasInvalidCell.value) {
        return;
    }

    form.transform((data) => ({
        rows: data.rows
            .filter((row) => row.type !== null)
            .map((row) => ({
                type: row.type,
                id: row.id,
                cells: Object.fromEntries(
                    Object.entries(row.cells).map(([date, value]) => [
                        date,
                        parseDuration(value),
                    ]),
                ),
            })),
    })).put(save.url(props.weekStart), {
        preserveScroll: true,
        onSuccess: reload,
    });
}
</script>

<template>
    <form class="space-y-4" @submit.prevent="saveWeek">
        <TimesheetGrid
            v-model:rows="form.rows"
            :days="grid.days"
            :editable="editable"
        />

        <template v-if="editable">
            <TimesheetAddRow :work-item-types="workItemTypes" @add="addRow" />

            <p v-if="hasInvalidCell" class="text-sm text-destructive">
                Enter time as hours and minutes (7:30) or hours (7.5), up to 24
                hours.
            </p>
            <InputError
                v-for="message in errorMessages"
                :key="message"
                :message="message"
            />

            <div class="flex justify-end">
                <Button
                    type="submit"
                    :disabled="form.processing || hasInvalidCell"
                >
                    Save week
                </Button>
            </div>
        </template>
    </form>
</template>
