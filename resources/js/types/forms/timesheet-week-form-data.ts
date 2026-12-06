import type { TimeEntryWorkItemKey } from '@/types';

export interface TimesheetWeekGridRow {
    type: TimeEntryWorkItemKey | null;
    id: number;
    label: string;
    cells: Record<string, number>;
    multiple_entry_dates: string[];
}

export interface TimesheetWeekGridData {
    days: string[];
    rows: TimesheetWeekGridRow[];
    day_totals: Record<string, number>;
    total_minutes: number;
}

export interface TimesheetWeekRowFormData {
    type: TimeEntryWorkItemKey | null;
    id: number;
    label: string;
    cells: Record<string, string>;
    multiple_entry_dates: string[];
}

export interface TimesheetWeekFormData {
    rows: TimesheetWeekRowFormData[];
}

export interface TimesheetRejectFormData {
    rejection_reason: string;
}
