import type {
    TimesheetWeekGridRow,
    TimesheetWeekRowFormData,
} from '@/types/forms';

/**
 * Formats a number of minutes as "7h 30m".
 */
export function formatMinutes(minutes: number): string {
    const hours = Math.floor(minutes / 60);
    const remainder = minutes % 60;

    return `${hours}h ${remainder}m`;
}

/**
 * Returns the Monday of the current week as "YYYY-MM-DD" (local time), for
 * the default value of the create form.
 */
export function currentWeekStart(): string {
    const date = new Date();
    const daysSinceMonday = (date.getDay() + 6) % 7;

    date.setDate(date.getDate() - daysSinceMonday);

    const pad = (part: number): string => String(part).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/**
 * Parses "7:30" or "7.5" (hours) into minutes. A blank value is zero and
 * anything else, including more than 24 hours, is null.
 */
export function parseDuration(value: string): number | null {
    const text = value.trim();

    if (text === '') {
        return 0;
    }

    const clock = /^(\d{1,2}):([0-5]\d)$/.exec(text);
    let minutes: number;

    if (clock) {
        minutes = Number(clock[1]) * 60 + Number(clock[2]);
    } else if (/^\d{1,2}(\.\d{1,2})?$/.test(text)) {
        minutes = Math.round(Number(text) * 60);
    } else {
        return null;
    }

    return minutes <= 1440 ? minutes : null;
}

/**
 * Formats minutes as the "h:mm" value of a grid cell. Zero is blank.
 */
export function toDurationInput(minutes: number): string {
    if (minutes === 0) {
        return '';
    }

    return `${Math.floor(minutes / 60)}:${String(minutes % 60).padStart(2, '0')}`;
}

/**
 * Turns grid rows from the server into editable form rows.
 */
export function toWeekFormRows(
    rows: TimesheetWeekGridRow[],
): TimesheetWeekRowFormData[] {
    return rows.map((row) => ({
        type: row.type,
        id: row.id,
        label: row.label,
        cells: Object.fromEntries(
            Object.entries(row.cells).map(([date, minutes]) => [
                date,
                toDurationInput(minutes),
            ]),
        ),
        multiple_entry_dates: [...row.multiple_entry_dates],
    }));
}
