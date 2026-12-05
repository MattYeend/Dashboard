import type { TimeEntry } from '@/types';

/**
 * Returns today's date as "YYYY-MM-DD" in local time.
 */
export function todayDate(): string {
    const date = new Date();
    const pad = (part: number): string => String(part).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/**
 * Returns the work item's name, falling back to its type and ID.
 */
export function workItemLabel(timeEntry: TimeEntry): string {
    return (
        timeEntry.timeable?.label ??
        `${timeEntry.timeable_type ?? 'item'} #${timeEntry.timeable_id}`
    );
}
