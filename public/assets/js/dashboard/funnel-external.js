/** What the newsletter service reports about an automation and its e-mails, in words. */

/** The most e-mails of an automation the funnel shows. */
export const MAX_REACH_MAILS = 10;

const UNITS = [[1440, 'Tag', 'Tagen'], [60, 'Stunde', 'Stunden'], [1, 'Minute', 'Minuten']];
const TRIGGERS = { segment: 'Startet, wenn ein Kontakt in ein Segment kommt', new_contact: 'Startet bei jedem neuen Kontakt' };

/** The pause before an e-mail in words, from minutes; "" when unknown. */
export function waitText(minutes) {
    if (typeof minutes !== 'number') return '';
    let rest = minutes;
    const parts = [];
    for (const [size, one, many] of UNITS) {
        const count = Math.floor(rest / size);
        rest %= size;
        if (count) parts.push(`${count.toLocaleString('de-DE')} ${count === 1 ? one : many}`);
    }
    return parts.length ? `nach ${parts.join(' ')}` : 'sofort';
}

/** What starts the automation, or "" when unknown. */
export const triggerText = automation => TRIGGERS[automation?.trigger] ?? '';

/** The fetched report of an automation, or null. */
export const automationOf = (funnel, id) => funnel.newsletter?.automations?.find(item => item.id === id) ?? null;

/** The fetched report of one e-mail, or null. */
export const mailOf = (funnel, id) => funnel.newsletter?.mails?.find(item => item.id === id) ?? null;
