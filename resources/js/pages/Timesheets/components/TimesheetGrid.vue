<script setup lang="ts">
import { computed } from 'vue';
import { formatDate } from '@/lib/formatters';
import { formatMinutes, parseDuration } from '@/lib/timesheets';
import type { TimesheetWeekRowFormData } from '@/types/forms';
import TimesheetGridRow from './TimesheetGridRow.vue';

const props = defineProps<{
    days: string[];
    editable: boolean;
}>();

const rows = defineModel<TimesheetWeekRowFormData[]>('rows', {
    required: true,
});

// A preview while typing. The saved totals are recalculated on the server.
const dayTotals = computed(() =>
    props.days.map((day) =>
        rows.value.reduce(
            (sum, row) => sum + (parseDuration(row.cells[day] ?? '') ?? 0),
            0,
        ),
    ),
);

const weekTotal = computed(() =>
    dayTotals.value.reduce((sum, total) => sum + total, 0),
);

function updateCell(index: number, date: string, value: string): void {
    rows.value = rows.value.map((row, position) =>
        position === index
            ? { ...row, cells: { ...row.cells, [date]: value } }
            : row,
    );
}
</script>

<template>
    <div class="overflow-x-auto rounded-lg border">
        <table class="w-full text-sm">
            <thead>
                <tr class="border-b border-gray-500 text-xs text-gray-400">
                    <th scope="col" class="p-2 text-left">Work item</th>
                    <th
                        v-for="day in days"
                        :key="day"
                        scope="col"
                        class="p-2 text-left"
                    >
                        {{ formatDate(day) }}
                    </th>
                    <th scope="col" class="p-2 text-right">Total</th>
                </tr>
            </thead>
            <tbody>
                <TimesheetGridRow
                    v-for="(row, index) in rows"
                    :key="`${row.type}:${row.id}`"
                    :row="row"
                    :days="days"
                    :editable="editable"
                    @update-cell="
                        (date, value) => updateCell(index, date, value)
                    "
                />
                <tr v-if="rows.length === 0">
                    <td
                        :colspan="days.length + 2"
                        class="p-4 text-center text-gray-400"
                    >
                        No time logged for this week.
                    </td>
                </tr>
            </tbody>
            <tfoot>
                <tr class="border-t border-gray-500 font-medium">
                    <th scope="row" class="p-2 text-left">Total</th>
                    <td
                        v-for="(total, index) in dayTotals"
                        :key="days[index]"
                        class="p-2"
                    >
                        {{ formatMinutes(total) }}
                    </td>
                    <td class="p-2 text-right">
                        {{ formatMinutes(weekTotal) }}
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>
</template>
