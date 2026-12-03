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
