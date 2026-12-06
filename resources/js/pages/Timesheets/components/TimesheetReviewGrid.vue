<script setup lang="ts">
import { computed } from 'vue';
import { toWeekFormRows } from '@/lib/timesheets';
import type { TimesheetWeekGridData } from '@/types/forms';
import TimesheetGrid from './TimesheetGrid.vue';

const props = defineProps<{
    grid: TimesheetWeekGridData;
}>();

const rows = computed(() => toWeekFormRows(props.grid.rows));
</script>

<template>
    <div class="space-y-2">
        <h2 class="text-sm font-medium text-gray-400">Time logged</h2>
        <TimesheetGrid :rows="rows" :days="grid.days" :editable="false" />
    </div>
</template>
