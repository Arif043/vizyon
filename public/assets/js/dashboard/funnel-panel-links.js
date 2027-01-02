/** Tracked links for e-mails: clicks, add, change, remove and copy the address. */
import { button, el, field, number } from './funnel-dom.js';
import { MAX_LINKS, addLink, ofType, removeStep } from './funnel-model.js';

/** The part of the follow-up panel that lists the links. */
export function linksPart(ctx) {
    const links = ofType(ctx.funnel, 'link');
    const list = el('ul', 'funnel-items');
    list.append(...links.map(node => item(ctx, node)));
    const add = button('Link hinzufügen', 'button button-secondary', () => ctx.edit(() => addLink(ctx.funnel), true));
    add.disabled = links.length >= MAX_LINKS;
    return [el('h4', '', 'Links in E-Mail'),
        el('p', 'general-hint', 'Vizyon zählt jeden Klick und leitet zum Ziel weiter. Virenscanner, die Links vorab öffnen, können die Zahl erhöhen.'),
        ...(links.length ? [list] : [el('p', 'cms-notice', 'Noch kein Link.')]), add];
}

function item(ctx, node) {
    const entry = el('li', 'funnel-item');
    const clicks = ctx.source ? 'Klicks nicht je Quelle' : `${number(ctx.funnel.clicks?.[node.id] ?? 0)} Klicks`;
    const head = el('div', 'funnel-item-head');
    head.append(el('strong', '', node.title), el('span', 'general-hint', clicks));
    entry.append(head, ...address(node), settings(ctx, node));
    return entry;
}

function address(node) {
    const url = node.settings?.url ?? '';
    if (!url) return [el('p', 'general-hint', 'Die Adresse für die E-Mail erscheint nach dem Speichern (dafür muss WEBSITE_ORIGIN gesetzt sein).')];
    const status = el('span', 'general-hint');
    status.setAttribute('role', 'status');
    const copy = button('Adresse kopieren', 'button button-quiet', async () => {
        try { await navigator.clipboard.writeText(url); status.textContent = 'Kopiert.'; }
        catch { status.textContent = 'Kopieren nicht möglich. Bitte die Adresse markieren.'; }
    });
    return [el('p', 'funnel-link-url', url), copy, status];
}

function settings(ctx, node) {
    const box = el('details', 'funnel-details');
    const errors = key => ctx.errors[`${node.id}.${key}`];
    box.open = !node.settings.target || Boolean(errors('target'));
    const input = (key, label, value, change) => field(`funnel-field-${node.id}-${key}`, label,
        { value, error: errors(key), change: text => ctx.edit(() => change(text)) });
    box.append(el('summary', 'button button-secondary', 'Bearbeiten'),
        input('title', 'Name des Links', node.title, text => { node.title = text; }),
        input('target', 'Ziel: Pfad wie /termin oder Adresse mit https://', node.settings.target, text => { node.settings = { ...node.settings, target: text }; }),
        button('Link entfernen', 'button button-secondary', () => ctx.edit(() => removeStep(ctx.funnel, node.id), true)));
    return box;
}
