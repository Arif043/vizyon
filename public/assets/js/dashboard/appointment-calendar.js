import { elementNode } from './element-core.js';
import { addDays } from './appointment-fields.js';

const weekdayShort = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
const dayLabel = new Intl.DateTimeFormat('de-DE', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' });
const shortDay = new Intl.DateTimeFormat('de-DE', { weekday: 'short', day: '2-digit', month: '2-digit', timeZone: 'UTC' });
const monthLabel = new Intl.DateTimeFormat('de-DE', { month: 'long', year: 'numeric', timeZone: 'UTC' });
const visible = 3;

/** Returns the weekday of "YYYY-MM-DD", 0 = Monday. */
export function weekday(date) { return (new Date(`${date}T00:00:00Z`).getUTCDay() + 6) % 7; }

/** Returns the first and last day the view shows around an anchor day: Monday to Sunday, or the whole month. */
export function calendarRange(view, anchor) {
    if (view === 'week') { const from = addDays(anchor, -weekday(anchor)); return { from, to: addDays(from, 6) }; }
    const from = `${anchor.slice(0, 8)}01`; const next = new Date(`${from}T00:00:00Z`); next.setUTCMonth(next.getUTCMonth() + 1);
    return { from, to: addDays(next.toISOString().slice(0, 10), -1) };
}

/** Moves the anchor one week or month back (-1) or forward (+1). */
export function shiftAnchor(view, anchor, step) {
    if (view === 'week') return addDays(anchor, 7 * step);
    const date = new Date(`${anchor.slice(0, 8)}01T00:00:00Z`); date.setUTCMonth(date.getUTCMonth() + step);
    return date.toISOString().slice(0, 10);
}

/** Describes the shown period, for example "Dezember 2026" or "07.12. bis 13.12.2026". */
export function rangeLabel(view, { from, to }) {
    return view === 'month' ? monthLabel.format(new Date(`${from}T00:00:00Z`)) : `${shortDay.format(new Date(`${from}T00:00:00Z`))} bis ${shortDay.format(new Date(`${to}T00:00:00Z`))}${to.slice(0, 4)}`;
}

function days({ from, to }) {
    const list = []; for (let day = from; day <= to; day = addDays(day, 1)) list.push(day);
    return list;
}

function byDay(bookings) {
    const map = new Map();
    for (const booking of bookings) { const day = booking.start.slice(0, 10); map.set(day, [...(map.get(day) || []), booking]); }
    return map;
}

function bookingLabel(booking) { return booking.anonymized ? 'Anonymisiert' : booking.name; }

/** One booking as a link to its detail; cancelled ones stay visible but muted. */
function chip(booking, statusLabels) {
    const link = elementNode('a', '', 'appointment-chip'); link.href = `#appointments/bookings/${booking.id}`; link.dataset.appointmentLink = '';
    link.dataset.status = booking.status; link.append(elementNode('time', booking.start.slice(11)), elementNode('span', bookingLabel(booking)));
    link.setAttribute('aria-label', `${booking.start.slice(11)} Uhr, ${bookingLabel(booking)}, ${booking.type.name}, ${statusLabels[booking.status]}`);
    const item = elementNode('li'); item.append(link); return item;
}

/** Seven days with all their bookings; empty days say so. */
export function weekView(range, bookings, today, statusLabels) {
    const grouped = byDay(bookings); const list = elementNode('ol', '', 'appointment-calendar-week');
    list.append(...days(range).map(day => {
        const item = elementNode('li', '', 'appointment-calendar-day'); const heading = elementNode('h3', shortDay.format(new Date(`${day}T00:00:00Z`)));
        if (day === today) item.setAttribute('aria-current', 'date');
        const entries = grouped.get(day) || []; const chips = elementNode('ul', '', 'appointment-chips');
        chips.append(...entries.map(booking => chip(booking, statusLabels)));
        item.append(heading, entries.length ? chips : elementNode('p', 'Keine Buchungen', 'general-hint')); return item;
    }));
    return list;
}

/** A month grid; each day opens its list, wide screens also show the first bookings. */
export function monthView(range, bookings, today, statusLabels, openDay) {
    const grouped = byDay(bookings); const grid = elementNode('ol', '', 'appointment-calendar-month');
    grid.append(...weekdayShort.map(name => { const head = elementNode('li', name, 'appointment-calendar-head'); head.setAttribute('aria-hidden', 'true'); return head; }));
    for (let blank = 0; blank < weekday(range.from); blank++) grid.append(elementNode('li', '', 'appointment-calendar-blank'));
    grid.append(...days(range).map(day => {
        const entries = grouped.get(day) || []; const active = entries.filter(booking => booking.status === 'confirmed').length;
        const item = elementNode('li', '', 'appointment-calendar-cell'); if (day === today) item.setAttribute('aria-current', 'date');
        const button = elementNode('button', String(Number(day.slice(8))), 'appointment-calendar-date'); button.type = 'button';
        button.setAttribute('aria-label', `${dayLabel.format(new Date(`${day}T00:00:00Z`))}: ${entries.length === 1 ? '1 Buchung' : `${entries.length} Buchungen`}`);
        button.addEventListener('click', () => openDay(day));
        if (active) button.append(elementNode('span', String(active), 'appointment-calendar-count'));
        const chips = elementNode('ul', '', 'appointment-chips'); chips.append(...entries.slice(0, visible).map(booking => chip(booking, statusLabels)));
        item.append(button, chips);
        if (entries.length > visible) item.append(elementNode('p', `+ ${entries.length - visible} weitere`, 'appointment-calendar-more'));
        return item;
    }));
    return grid;
}
