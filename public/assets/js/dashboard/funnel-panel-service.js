/** The automation of the newsletter service: its choice, and its e-mails with waits and numbers, read-only. */
import { el, field, number } from './funnel-dom.js';
import { MAX_REACH_MAILS, automationOf, mailOf, triggerText, waitText } from './funnel-external.js';
import { mails, nodeOf, serviceName, setAutomation } from './funnel-model.js';

/** The choice of the automation; the same control appears under "Versand". */
export function automationField(ctx) {
    const data = ctx.funnel.newsletter;
    if (!data?.configured) return el('p', 'funnel-issue', 'Reach ist nicht eingerichtet: REACH_API_TOKEN und REACH_PROFILE_UUID in der .env setzen.');
    if (!data.fetchedAt) return el('p', 'general-hint', 'Noch nichts abgerufen. „vizyon mail:send“ (der Cron) holt die Automationen aus Reach.');
    const chosen = nodeOf(ctx.funnel, 'reach')?.settings.automation ?? '';
    const choices = [['', 'Automation wählen …'], ...data.automations.map(item => [item.id, item.name])];
    if (chosen && !automationOf(ctx.funnel, chosen)) choices.push([chosen, 'Nicht mehr im letzten Abruf']);
    return field('funnel-field-automation', `Automation in ${serviceName(ctx.funnel)}`, {
        kind: 'select', choices, value: chosen, error: ctx.errors['reach.automation'],
        change: value => ctx.edit(() => setAutomation(ctx.funnel, value), true),
    });
}

/** The panel part shown while the newsletter service sends. */
export function servicePart(ctx) {
    const found = automationOf(ctx.funnel, nodeOf(ctx.funnel, 'reach')?.settings.automation);
    const own = mails(ctx.funnel).sent.length;
    const kept = own ? [el('p', 'general-hint', `Die ${own} E-Mails von Vizyon bleiben gespeichert, werden aber nicht gesendet.`)] : [];
    return [el('p', 'general-hint', `${serviceName(ctx.funnel)} verschickt die Follow-ups. Reihenfolge und Wartezeit änderst du dort.`),
        automationField(ctx), ...(found ? emails(ctx.funnel, found) : []), ...kept];
}

function emails(funnel, automation) {
    const parts = triggerText(automation) ? [el('p', '', `${triggerText(automation)}.`)] : [];
    if (!automation.emails) return [...parts, el('p', 'funnel-issue', `Die E-Mails dieser Automation sind noch nicht abgerufen. „vizyon mail:send“ holt sie aus ${serviceName(funnel)}.`)];
    if (!automation.emails.length) return [...parts, el('p', 'general-hint', 'Diese Automation verschickt keine E-Mails.')];
    const list = el('ol', 'funnel-items');
    let before = null;
    for (const { id, wait } of automation.emails.slice(0, MAX_REACH_MAILS)) {
        const report = mailOf(funnel, id);
        list.append(entry(report, wait, before));
        before = report;
    }
    if (automation.emails.length > MAX_REACH_MAILS) parts.push(el('p', 'funnel-issue', `Diese Automation hat ${automation.emails.length} E-Mails. Angezeigt werden nur die ersten ${MAX_REACH_MAILS}.`));
    const stand = new Date(funnel.newsletter.fetchedAt).toLocaleString('de-DE', { dateStyle: 'medium', timeStyle: 'short' });
    return [...parts, list, el('p', 'general-hint', `Gesamtzahlen seit Beginn, nicht je Quelle. Stand: ${stand}`)];
}

function entry(report, wait, before) {
    const node = el('li', 'funnel-item');
    const when = waitText(wait);
    node.append(el('strong', '', report?.subject ?? 'E-Mail nicht im letzten Abruf'));
    if (when) node.append(el('span', 'general-hint', when));
    if (!report) return node;
    const counts = [['sent', 'gesendet'], ['opened', 'geöffnet'], ['clicked', 'geklickt'], ['unsubscribed', 'abgemeldet'], ['bounced', 'unzustellbar']];
    node.append(el('span', '', counts.map(([key, label]) => `${number(report[key] ?? 0)} ${label}`).join(' · ')));
    if (before?.sent > 0 && report.sent <= before.sent) {
        node.append(el('span', 'general-hint', `${number(Math.round((before.sent - report.sent) / before.sent * 1000) / 10)} % weniger als bei der E-Mail davor (wer noch wartet, zählt nicht mit)`));
    }
    return node;
}
