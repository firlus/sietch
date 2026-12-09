/**
 * Date and number formatting per the design system ("Inhalt und Ton"):
 * 24h, "Heute", "Morgen", weekday for the next six days, otherwise "Fr, 11. Dez".
 */
const WEEKDAYS = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
const WEEKDAYS_LONG = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
const MONTHS = ['Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'];
const MONTHS_LONG = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

/** Local date as YYYY-MM-DD. */
export function isoDate(date: Date): string {
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${date.getFullYear()}-${month}-${day}`;
}

export function parseIsoDate(value: string): Date {
    const [year, month, day] = value.split('-').map(Number);

    return new Date(year, month - 1, day);
}

export function today(): Date {
    const now = new Date();

    return new Date(now.getFullYear(), now.getMonth(), now.getDate());
}

export function addDays(date: Date, days: number): Date {
    const copy = new Date(date);
    copy.setDate(copy.getDate() + days);

    return copy;
}

/** Whole days from today to the given ISO date (negative = past). */
export function daysFromToday(value: string): number {
    return Math.round((parseIsoDate(value).getTime() - today().getTime()) / 86_400_000);
}

/** "Heute", "Morgen", "Gestern", "Fr" (next six days), otherwise "Fr, 11. Dez" (+ year if not this year). */
export function formatDay(value: string): string {
    const diff = daysFromToday(value);
    if (diff === 0) {
        return 'Heute';
    }
    if (diff === 1) {
        return 'Morgen';
    }
    if (diff === -1) {
        return 'Gestern';
    }
    const date = parseIsoDate(value);
    if (diff > 1 && diff < 7) {
        return WEEKDAYS[date.getDay()];
    }
    const label = `${WEEKDAYS[date.getDay()]}, ${date.getDate()}. ${MONTHS[date.getMonth()]}`;

    return date.getFullYear() === today().getFullYear() ? label : `${label} ${date.getFullYear()}`;
}

/** Long form for headings: "Freitag, 11. Dezember". */
export function formatDayLong(value: string): string {
    const date = parseIsoDate(value);

    return `${WEEKDAYS_LONG[date.getDay()]}, ${date.getDate()}. ${MONTHS_LONG[date.getMonth()]}`;
}

export function formatDue(date: string | null, time: string | null): string | null {
    if (!date) {
        return null;
    }

    return time ? `${formatDay(date)}, ${time}` : formatDay(date);
}

export type DueTone = 'overdue' | 'today' | null;

export function dueTone(date: string | null, closed: boolean): DueTone {
    if (!date || closed) {
        return null;
    }
    const diff = daysFromToday(date);

    return diff < 0 ? 'overdue' : diff === 0 ? 'today' : null;
}

/** Relative time only for the past 24 hours ("vor 3 Min."), otherwise a day label with time. */
export function formatTimestamp(value: string): string {
    const date = new Date(value);
    const seconds = Math.round((Date.now() - date.getTime()) / 1000);
    if (seconds < 60) {
        return 'gerade eben';
    }
    if (seconds < 3600) {
        return `vor ${Math.floor(seconds / 60)} Min.`;
    }
    if (seconds < 86_400) {
        return `vor ${Math.floor(seconds / 3600)} Std.`;
    }
    const time = `${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;

    return `${formatDay(isoDate(date))}, ${time}`;
}

export function formatDuration(minutes: number | null): string | null {
    if (!minutes) {
        return null;
    }
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;
    if (hours === 0) {
        return `${rest} Min.`;
    }

    return rest === 0 ? `${hours} Std.` : `${hours} Std. ${rest} Min.`;
}

/** "1 Aufgabe", "3 Aufgaben". */
export function countTasks(count: number): string {
    return count === 1 ? '1 Aufgabe' : `${count} Aufgaben`;
}

export function greeting(name: string): string {
    const hour = new Date().getHours();
    const first = name.split(' ')[0];
    if (hour < 11) {
        return `Guten Morgen, ${first}`;
    }
    if (hour < 18) {
        return `Hallo, ${first}`;
    }

    return `Guten Abend, ${first}`;
}

/** Short list date: time today, weekday this week, otherwise "11. Dez" (with year when not this year). */
export function formatListDate(value: string | null): string {
    if (!value) {
        return '';
    }
    const date = new Date(value);
    const days = Math.round((today().getTime() - new Date(date.getFullYear(), date.getMonth(), date.getDate()).getTime()) / 86_400_000);
    if (days === 0) {
        return `${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
    }
    if (days === 1) {
        return 'Gestern';
    }
    if (days > 1 && days < 7) {
        return WEEKDAYS[date.getDay()];
    }

    return `${date.getDate()}. ${MONTHS[date.getMonth()]}${date.getFullYear() !== today().getFullYear() ? ` ${date.getFullYear()}` : ''}`;
}

/** Full date and time, e.g. "Mi, 9. Dezember 2026, 14:05". */
export function formatDateTime(value: string): string {
    const date = new Date(value);

    return `${WEEKDAYS[date.getDay()]}, ${date.getDate()}. ${MONTHS_LONG[date.getMonth()]} ${date.getFullYear()}, ${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
}
