/** Side panel parts of tracked links and of the automation of the newsletter service. */
import { el, number } from './funnel-edges.js';
import { MAX_REACH_MAILS, details, missing, report, triggerText, waitText } from './funnel-external.js';
import { edgeStat } from './funnel-flow.js';
import { serviceName } from './funnel-followup.js';
import { TYPES, nodeOf } from './funnel-rules.js';

/** Numbers of a link or automation step, with their time frame. */
export function externalNumbers(funnel, node, view) {
    const section = el('section', 'funnel-inspector-part');
    const link = node.type === 'link';
    section.append(el('h3', '', link ? `Zahlen der letzten ${view.days} Tage` : 'Zahlen seit Beginn der Automation'));
    const gap = missing(funnel, node, view);
    if (gap) {
        section.append(el('p', 'general-hint', view.source ? 'Diese Zahlen lassen sich nicht nach Quellen trennen. Wähle „Alle Quellen“.' : 'Noch keine Zahlen für diesen Schritt.'));
        return section;
    }
    section.append(el('p', 'funnel-inspector-figure', `${number(view.totals[node.id] ?? 0)} ${TYPES[node.type].count}`));
    if (link) section.append(el('p', 'general-hint', 'Virenscanner und Mail-Programme, die Links vorab öffnen, können die Zahl erhöhen.'));
    else section.append(...reported(funnel, node, view));
    return section;
}

function reported(funnel, node, view) {
    const parts = [el('p', '', details(funnel, node))];
    if (node.type === 'reachmail') parts.push(el('p', '', `${number(report(funnel, node).bounced ?? 0)} unzustellbar`));
    for (const edge of funnel.edges.filter(item => item.from === node.id)) {
        const stat = edgeStat(funnel, view.totals, edge);
        if (stat && stat.rate !== null) parts.push(el('p', '', `${number(stat.rate)} % haben auch „${nodeOf(funnel, edge.to).title}“ bekommen. Wer noch wartet, zählt nicht mit.`));
    }
    const stand = new Date(funnel.newsletter.fetchedAt).toLocaleString('de-DE', { dateStyle: 'medium', timeStyle: 'short' });
    parts.push(el('p', 'general-hint', `Gesamtzahlen aus Reach, unabhängig vom Zeitraum. Stand: ${stand}`));
    return parts;
}

/** Settings of a link (its address for the e-mail) or of the automation step (the automation, its trigger and e-mails). */
export function externalSettings(funnel, node, change) {
    if (node.type === 'link') return address(node);
    if (node.type !== 'reach') return [];
    const data = funnel.newsletter;
    if (!data?.configured) return [el('p', 'funnel-inspector-issue', 'Reach ist nicht eingerichtet: REACH_API_TOKEN und REACH_PROFILE_UUID in der .env setzen.')];
    if (!data.fetchedAt) return [el('p', 'general-hint', 'Noch nichts abgerufen. „vizyon mail:send“ (der Cron) holt die Automationen aus Reach.')];
    return [automation(node, data, change), ...flow(funnel, node)];
}

function address(node) {
    const url = node.settings?.url ?? '';
    if (!url) return [el('p', 'general-hint', 'Die Adresse für die E-Mail erscheint nach dem Speichern (dafür muss WEBSITE_ORIGIN gesetzt sein).')];
    const status = el('span', 'general-hint');
    status.setAttribute('role', 'status');
    const copy = el('button', 'funnel-copy', 'Adresse kopieren');
    copy.type = 'button';
    copy.addEventListener('click', async () => {
        try { await navigator.clipboard.writeText(url); status.textContent = 'Kopiert.'; }
        catch { status.textContent = 'Kopieren nicht möglich. Bitte die Adresse markieren.'; }
    });
    return [el('p', 'general-hint', 'Diese Adresse gehört in die E-Mail in Reach:'), el('p', 'funnel-link-url', url), copy, status];
}

function automation(node, data, change) {
    const wrap = el('div', 'campaign-field');
    const select = el('select');
    select.id = 'funnel-field-automation';
    const chosen = node.settings.automation ?? '';
    const options = [new Option('Automation wählen …', ''), ...data.automations.map(item => new Option(item.name, item.id))];
    if (chosen && !data.automations.some(item => item.id === chosen)) options.push(new Option('Nicht mehr im letzten Abruf', chosen));
    select.append(...options);
    select.value = chosen;
    select.addEventListener('change', () => change(node, 'automation', select.value));
    const caption = el('label', '', 'Automation in Reach');
    caption.htmlFor = select.id;
    wrap.append(caption, select);
    return wrap;
}

/** Trigger and e-mails of the chosen automation, as the last fetch reported them. */
function flow(funnel, node) {
    const found = report(funnel, node);
    if (!found) return [];
    if (!found.emails) return [el('p', 'funnel-inspector-issue', `Die E-Mails dieser Automation sind noch nicht abgerufen. „vizyon mail:send“ (der Cron) holt sie aus ${serviceName(funnel)}; lade danach die Seite neu.`)];
    const parts = triggerText(found) ? [el('p', '', `${triggerText(found)}.`)] : [];
    if (!found.emails.length) return [...parts, el('p', 'general-hint', 'Diese Automation verschickt keine E-Mails.')];
    return [...parts, el('h4', '', 'E-Mails in ihrer Reihenfolge'), mailList(funnel, found.emails), ...capped(found.emails.length)];
}

function mailList(funnel, emails) {
    const list = el('ol');
    for (const { id, wait } of emails.slice(0, MAX_REACH_MAILS)) {
        const subject = funnel.newsletter.mails.find(item => item.id === id)?.subject ?? 'E-Mail nicht im letzten Abruf';
        const when = waitText(wait);
        list.append(el('li', '', when ? `${subject} (${when})` : subject));
    }
    return list;
}

function capped(total) {
    return total > MAX_REACH_MAILS ? [el('p', 'funnel-inspector-issue', `Diese Automation hat ${total} E-Mails. Angezeigt werden nur die ersten ${MAX_REACH_MAILS}.`)] : [];
}
