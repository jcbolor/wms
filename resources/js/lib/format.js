const relative = new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' });
const dateTime = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' });
const date = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' });

const units = [
    ['year', 365 * 24 * 3600],
    ['month', 30 * 24 * 3600],
    ['week', 7 * 24 * 3600],
    ['day', 24 * 3600],
    ['hour', 3600],
    ['minute', 60],
];

/** "3 hours ago", "yesterday", "just now". */
export function timeAgo(iso) {
    if (!iso) {
        return '';
    }

    const seconds = (new Date(iso).getTime() - Date.now()) / 1000;

    for (const [unit, size] of units) {
        if (Math.abs(seconds) >= size) {
            return relative.format(Math.round(seconds / size), unit);
        }
    }

    return 'just now';
}

export function formatDateTime(iso) {
    return iso ? dateTime.format(new Date(iso)) : '';
}

/** A date-only value ("2026-12-19") as "Dec 19, 2026", read in local time so it never shifts a day. */
export function formatDate(value) {
    if (!value) {
        return '';
    }

    const [year, month, day] = value.slice(0, 10).split('-').map(Number);

    return date.format(new Date(year, month - 1, day));
}

export function initials(name = '') {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0].toUpperCase())
        .join('');
}

/** "240" minutes → "4 h", "90" → "1 h 30 min". */
export function formatMinutes(minutes) {
    if (!minutes) {
        return '';
    }

    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    return [hours ? `${hours} h` : '', rest ? `${rest} min` : ''].filter(Boolean).join(' ');
}

/** Drops trailing zeros from a decimal string: "10.0000" → "10". */
export function formatDecimal(value) {
    return value === null || value === undefined ? '' : String(Number(value));
}

/** A fresh idempotency key, so a retried confirmation is only posted once. */
export function newKey() {
    return crypto.randomUUID?.() ?? `${Date.now()}-${Math.random().toString(36).slice(2)}`;
}
