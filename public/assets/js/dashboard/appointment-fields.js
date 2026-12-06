import { elementNode } from './element-core.js';

export const weekdays = ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];

const dayFormat = new Intl.DateTimeFormat('de-DE', { weekday: 'short', day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'UTC' });

/** Formats "YYYY-MM-DD" as a German date with weekday, independent of the browser zone. */
export function formatDay(date) {
    return dayFormat.format(new Date(`${date}T00:00:00Z`));
}

/** Formats a local moment "YYYY-MM-DDTHH:MM" without converting zones. */
export function formatMoment(moment) {
    return `${formatDay(moment.slice(0, 10))}, ${moment.slice(11, 16)} Uhr`;
}

/** Adds days to "YYYY-MM-DD" in UTC so daylight saving never shifts the date. */
export function addDays(date, days) {
    const value = new Date(`${date}T00:00:00Z`); value.setUTCDate(value.getUTCDate() + days);
    return value.toISOString().slice(0, 10);
}

/** Marks fields `${prefix}-${key}` invalid and fills their `-error` text; clears the given keys first. */
export function fieldErrors(get, prefix, keys, fields = {}) {
    for (const key of keys) {
        const message = fields[key] || '';
        const input = get(`${prefix}-${key}`); const error = get(`${prefix}-${key}-error`);
        error.textContent = message; error.hidden = !message;
        if (message) input.setAttribute('aria-invalid', 'true'); else input.removeAttribute('aria-invalid');
    }
}

/** Creates a labelled input inside a wrapper; used for rows that the page builds at runtime. */
export function labelled(id, label, type, value = '') {
    const wrapper = elementNode('div', '', 'campaign-field');
    const caption = elementNode('label', label); caption.htmlFor = id;
    const input = document.createElement('input'); input.id = id; input.type = type; input.value = value;
    wrapper.append(caption, input);
    return { wrapper, input };
}

/** Creates a quiet button with visible text and an optional longer accessible name. */
export function quietButton(text, label = text) {
    const button = elementNode('button', text, 'button button-quiet'); button.type = 'button';
    if (label !== text) button.setAttribute('aria-label', label);
    return button;
}

/** Reads a number input; empty stays null so the server reports a missing value. */
export function numberValue(input) {
    return input.value === '' ? null : Number(input.value);
}
