/** Side panel parts of tracked links and of the automation of the newsletter service. */
import { el, number } from './funnel-edges.js';
import { details, missing, report } from './funnel-external.js';
import { edgeStat } from './funnel-flow.js';
import { TYPES, nodeOf } from './funnel-rules.js';

/** The most e-mails one automation step takes. */
export const MAX_REACH_MAILS = 10;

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

/** Settings of a link (its address for the e-mail) or of the automation step (automation and e-mails). */
export function externalSettings(funnel, node, change) {
    if (node.type === 'link') return address(node);
    if (node.type !== 'reach') return [];
    const data = funnel.newsletter;
    if (!data?.configured) return [el('p', 'funnel-inspector-issue', 'Reach ist nicht eingerichtet: REACH_API_TOKEN und REACH_PROFILE_UUID in der .env setzen.')];
    if (!data.fetchedAt) return [el('p', 'general-hint', 'Noch nichts abgerufen. „vizyon mail:send“ (der Cron) holt die Automationen aus Reach.')];
    return [automation(node, data, change), mails(node, data, change)];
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

/** Assigned e-mails first and numbered in their order; ticking appends, unticking removes. */
function mails(node, data, change) {
    const chosen = node.settings.mails ?? [];
    const set = el('fieldset', 'funnel-choices');
    set.append(el('legend', '', 'E-Mails dieser Automation, in ihrer Reihenfolge'));
    const rest = data.mails.map(item => item.id).filter(id => !chosen.includes(id));
    for (const id of [...chosen, ...rest]) {
        const found = data.mails.find(item => item.id === id);
        const box = Object.assign(el('input'), { type: 'checkbox', id: `funnel-mail-${id}`, checked: chosen.includes(id) });
        box.disabled = !box.checked && chosen.length >= MAX_REACH_MAILS;
        box.addEventListener('change', () => change(node, 'mails', box.checked ? [...chosen, id] : chosen.filter(other => other !== id)));
        const sent = found?.sentAt ? ` (${new Date(found.sentAt).toLocaleDateString('de-DE')})` : '';
        const place = box.checked ? `${chosen.indexOf(id) + 1}. ` : '';
        const label = el('label', 'funnel-choice');
        label.append(box, el('span', '', `${place}${found ? `${found.subject}${sent}` : 'Nicht mehr im letzten Abruf'}`));
        set.append(label);
    }
    if (!data.mails.length) set.append(el('p', 'general-hint', 'Reach meldet noch keine E-Mails von Automationen.'));
    return set;
}
