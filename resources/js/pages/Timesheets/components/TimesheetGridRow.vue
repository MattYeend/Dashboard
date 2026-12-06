<script setup lang="ts">
import { computed } from 'vue';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/formatters';
import { formatMinutes, parseDuration } from '@/lib/timesheets';
import type { TimesheetWeekRowFormData } from '@/types/forms';

const props = defineProps<{
    row: TimesheetWeekRowFormData;
    days: string[];
    editable: boolean;
}>();

const emit = defineEmits<{
    updateCell: [date: string, value: string];
}>();

const total = computed(() =>
    props.days.reduce(
        (sum, day) => sum + (parseDuration(props.row.cells[day] ?? '') ?? 0),
        0,
    ),
);

// A cell made of several entries is edited under Time Entries.
function isReadOnly(day: string): boolean {
    return (
        !props.editable ||
        props.row.type === null ||
        props.row.multiple_entry_dates.includes(day)
    );
}
</script>

<template>
    <tr class="border-b border-gray-500">
        <th scope="row" class="p-2 text-left font-normal">
            <span class="block text-xs text-gray-400 capitalize">
                {{ row.type ?? 'item' }}
            </span>
            {{ row.label }}
        </th>
        <td v-for="day in days" :key="day" class="p-2">
            <Input
                v-if="!isReadOnly(day)"
                :model-value="row.cells[day] ?? ''"
                inputmode="decimal"
                maxlength="5"
                placeholder="0:00"
                class="w-20"
                :aria-label="`${row.label}, ${formatDate(day)}`"
                :aria-invalid="parseDuration(row.cells[day] ?? '') === null"
                @update:model-value="emit('updateCell', day, String($event))"
            />
            <span
                v-else
                :title="
                    row.multiple_entry_dates.includes(day)
                        ? 'Several entries. Edit them under Time Entries.'
                        : undefined
                "
            >
                {{ row.cells[day] || '-' }}
            </span>
        </td>
        <td class="p-2 text-right">{{ formatMinutes(total) }}</td>
    </tr>
</template>
