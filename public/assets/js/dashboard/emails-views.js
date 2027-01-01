/** The list of the reusable e-mails and the read-only view of the newsletter service's e-mails. */
import { el, number } from './funnel-dom.js';
import { usageText } from './emails-editor.js';
import { waitText } from './funnel-external.js';

/** Rows of all stored e-mails; each opens its editor. */
export function renderList(root, emails) {
    root.querySelector('#emails-empty').hidden = emails.length > 0;
    root.querySelector('#emails-rows').replaceChildren(...emails.map(email => {
        const entry = el('li');
        const link = el('a', 'emails-row');
        link.setAttribute('href', `#emails/${email.id}`);
        link.append(el('strong', '', email.name), el('span', '', email.subject), el('span', 'general-hint', usageText(email.usedIn)));
        entry.append(link);
        return entry;
    }));
}

const COUNTS = [['sent', 'gesendet'], ['opened', 'geöffnet'], ['clicked', 'geklickt'], ['unsubscribed', 'abgemeldet'], ['bounced', 'unzustellbar']];

const counts = mail => COUNTS.map(([key, label]) => `${number(mail[key] ?? 0)} ${label}`).join(' · ');

/** The last fetch of the service: its automations with their e-mails. */
export function renderService(box, service) {
    if (!service?.configured) return box.replaceChildren(el('p', 'cms-notice', `${service?.name ?? 'Der Newsletter-Dienst'} ist nicht eingerichtet. Trage die Zugangsdaten in der .env ein.`));
    if (!service.fetchedAt) return box.replaceChildren(el('p', 'cms-notice', 'Noch nichts abgerufen. „vizyon mail:send“ (der Cron) holt die E-Mails.'));
    const stand = new Date(service.fetchedAt).toLocaleString('de-DE', { dateStyle: 'medium', timeStyle: 'short' });
    const series = service.automations.map(automation => group(automation, service.mails));
    if (!series.length) series.push(el('p', 'cms-notice', `${service.name} hat noch keine Automation. Lege sie dort an.`));
    box.replaceChildren(el('p', 'general-hint', `${service.name} · Stand: ${stand} · Gesamtzahlen seit Beginn`), ...series);
}

function group(automation, mails) {
    const section = el('section');
    const list = el('ol', 'emails-rows');
    list.append(...(automation.emails ?? []).map(({ id, wait }) => {
        const mail = mails.find(item => item.id === id);
        const entry = el('li', 'emails-row');
        entry.append(el('strong', '', mail?.subject ?? 'E-Mail nicht im letzten Abruf'), el('span', 'general-hint', waitText(wait)));
        if (mail) entry.append(el('span', '', counts(mail)));
        return entry;
    }));
    const empty = automation.emails ? 'Keine E-Mails.' : 'E-Mails noch nicht abgerufen.';
    section.append(el('h3', '', automation.name), list.children.length ? list : el('p', 'general-hint', empty));
    return section;
}
