/** Text-only DOM helpers of the booking widget; visitor and CMS texts never become HTML. */
export function node(tag, text = '', className = '') {
    const element = document.createElement(tag); element.textContent = text; if (className) element.className = className; return element;
}

/** Adds days to "YYYY-MM-DD" in UTC, so daylight saving never shifts the date. */
export function addDays(date, days) {
    const value = new Date(`${date}T00:00:00Z`); value.setUTCDate(value.getUTCDate() + days);
    return value.toISOString().slice(0, 10);
}

/** Returns today's date in a time zone; the browser's own zone when none is known. */
export function today(timezone, now = new Date()) {
    return new Intl.DateTimeFormat('en-CA', { ...(timezone ? { timeZone: timezone } : {}), year: 'numeric', month: '2-digit', day: '2-digit' }).format(now);
}

/** Formats "YYYY-MM-DD" with weekday in the page language, independent of the browser zone. */
export function formatDate(date, locale, long = true) {
    const options = long ? { weekday: 'long', day: 'numeric', month: 'long' } : { day: 'numeric', month: 'numeric', year: 'numeric' };
    return new Intl.DateTimeFormat(locale, { ...options, timeZone: 'UTC' }).format(new Date(`${date}T00:00:00Z`));
}

/** One radio choice with a visible label; the callback runs when it is chosen. */
export function choice(name, value, label, detail, onChoose) {
    const wrapper = node('label', '', 'appointment-booking-choice'); const input = document.createElement('input');
    input.type = 'radio'; input.name = name; input.value = value; input.addEventListener('change', () => onChoose(value));
    const text = node('span', label); wrapper.append(input, text);
    if (detail) wrapper.append(node('small', detail));
    return { wrapper, input };
}

/** The starts of one day as a labelled group of radio buttons. */
export function dayGroup(day, locale, onChoose) {
    const group = node('div', '', 'appointment-booking-day'); group.setAttribute('role', 'group');
    const heading = node('h3', formatDate(day.date, locale)); heading.id = `public-appointment-day-${day.date}`;
    group.setAttribute('aria-labelledby', heading.id);
    const times = node('div', '', 'appointment-booking-times');
    times.append(...day.slots.map(slot => choice('appointment-start', `${day.date}T${slot.start}`, slot.start, '', onChoose).wrapper));
    group.append(heading, times); return group;
}
