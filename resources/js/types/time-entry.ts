export type TimeEntryWorkItemKey = 'task' | 'project' | 'ticket';

export interface TimeEntryWorkItemType {
    key: TimeEntryWorkItemKey;
    label: string;
}

export interface TimeEntryWorkItem {
    id: number;
    label: string | null;
}

export interface TimeEntry {
    id: number;
    user_id: number | null;
    timesheet_id: number | null;
    timeable_type: TimeEntryWorkItemKey | null;
    timeable_id: number;
    entry_date: string;
    duration_minutes: number;
    duration_hours: number;
    description: string | null;
    is_billable: boolean;
    started_at: string | null;
    ended_at: string | null;
    meta: Record<string, unknown> | null;
    created_at: string;
    updated_at: string;
    deleted_at: string | null;
    restored_at: string | null;
    user?: { id: number; name: string } | null;
    timesheet?: { id: number; week_start: string } | null;
    timeable?: TimeEntryWorkItem | null;
    creator?: { id: number; name: string } | null;
    updater?: { id: number; name: string } | null;
    deleter?: { id: number; name: string } | null;
    restorer?: { id: number; name: string } | null;
}
