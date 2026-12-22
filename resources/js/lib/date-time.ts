/**
 * Format a moment the server sends as ISO 8601 in the reader's locale and time zone:
 * "Mar 5, 2026, 4:00 PM".
 */
export function dateTime(iso: string): string {
    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(iso));
}

/**
 * The calendar day (YYYY-MM-DD) of a date without a time, such as a due date. It is the day as
 * sent, never shifted to the reader's time zone. A date input takes this value.
 */
export function calendarDay(iso: string): string {
    return iso.slice(0, 10);
}

/**
 * Format a date without a time, such as a due date, as "Mar 5, 2026": the same day for every
 * reader, whatever their time zone.
 */
export function calendarDate(iso: string): string {
    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeZone: 'UTC',
    }).format(new Date(`${calendarDay(iso)}T00:00:00Z`));
}
