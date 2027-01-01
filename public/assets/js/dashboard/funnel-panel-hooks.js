/** The "Aufhänger" section of the form panel: compare, add, edit, reorder, remove, copy addresses and distribute. */
import { button, el, field, number } from './funnel-dom.js';
import { SAMPLE } from './funnel-flow.js';
import { MAX_HOOKS, addHook, bestHook, enough, hookNumbers, moveHook, removeHook } from './funnel-hooks.js';
import { nodeOf } from './funnel-model.js';

/** The parts of the section. */
export function hooksPart(ctx) {
    const rows = hookNumbers(ctx.funnel, ctx.source);
    const best = bestHook(rows);
    const list = el('ol', 'funnel-items');
    list.append(...rows.map((row, index) => item(ctx, row, index, rows.length, best)));
    const add = button('Aufhänger hinzufügen', 'button button-secondary', () => ctx.edit(() => addHook(ctx.funnel), true));
    add.disabled = rows.length >= MAX_HOOKS;
    const traced = nodeOf(ctx.funnel, ctx.source);
    return [el('h4', '', 'Aufhänger'),
        el('p', 'general-hint', 'Die Botschaft, mit der du auf das Angebot aufmerksam machst. Jeder hat eine eigene Adresse der Seite; für Kampagnen hängst du &utm_source=… an.'),
        ...(traced ? [el('p', 'general-hint', `Zahlen nur für die Quelle „${traced.title}“.`)] : []),
        ...(rows.length > 1 && rows.filter(enough).length < 2 ? [el('p', 'general-hint', `Noch zu wenig Daten für einen Vergleich: mindestens ${SAMPLE} Aufrufe je Aufhänger.`)] : []),
        ...(ctx.errors['optin.hooks'] ? [el('p', 'field-error', ctx.errors['optin.hooks'])] : []),
        list, add, distribution(ctx)];
}

function distribution(ctx) {
    const node = nodeOf(ctx.funnel, 'optin');
    const label = el('label', 'funnel-choice');
    const box = Object.assign(el('input'), { type: 'checkbox', id: 'funnel-hook-random', checked: node.settings.hookRandom === true });
    box.addEventListener('change', () => ctx.edit(() => { node.settings = { ...node.settings, hookRandom: box.checked }; }));
    label.append(box, el('span', '', 'Besucher ohne Aufhänger-Link zufällig auf alle Aufhänger verteilen'));
    return label;
}

function item(ctx, row, index, count, best) {
    const { hook } = row;
    const entry = el('li', 'funnel-item');
    const head = el('div', 'funnel-item-head');
    head.append(el('strong', '', hook.name));
    if (index === 0) head.append(el('span', 'campaign-state', 'Standard'));
    if (hook.id === best) head.append(el('span', 'campaign-state', 'Beste Eintragungsrate'));
    else if (count > 1 && !enough(row)) head.append(el('span', 'general-hint', 'noch zu wenig Daten'));
    entry.append(head, numbers(row), ...address(hook), editor(ctx, hook, index, count));
    return entry;
}

function numbers(row) {
    const list = el('dl', 'funnel-hook-numbers');
    const rate = row.rate === null ? '' : ` (${number(row.rate)} %)`;
    for (const [term, value] of [['Aufrufe', number(row.views)], ['Eingetragen', `${number(row.requests)}${rate}`], ['Bestätigt', number(row.confirmations)], ['Ziel', number(row.nextSteps)]]) {
        const pair = el('div');
        pair.append(el('dt', '', term), el('dd', '', value));
        list.append(pair);
    }
    return list;
}

function address(hook) {
    if (!hook.url) return [el('p', 'general-hint', hook.fresh ? 'Die Adresse erscheint nach dem Speichern.' : 'Keine Adresse: dafür braucht es eine eigene Seite und WEBSITE_ORIGIN.')];
    const status = el('span', 'general-hint');
    status.setAttribute('role', 'status');
    const copy = button('Adresse kopieren', 'button button-quiet', async () => {
        try { await navigator.clipboard.writeText(hook.url); status.textContent = 'Kopiert.'; }
        catch { status.textContent = 'Kopieren nicht möglich. Bitte die Adresse markieren.'; }
    });
    copy.setAttribute('aria-label', `Adresse von „${hook.name}“ kopieren`);
    return [el('p', 'funnel-link-url', hook.url), copy, status];
}

function editor(ctx, hook, index, count) {
    const box = el('details', 'funnel-details');
    const error = key => ctx.errors[`optin.hooks.${index}.${key}`];
    box.open = count === 1 || Boolean(hook.fresh) || ['name', 'heading', 'intro'].some(error);
    const input = (key, label, kind = 'text', hint = '') => field(`funnel-field-hook-${hook.id}-${key}`, label,
        { kind, hint, value: hook[key], error: error(key), change: value => ctx.edit(() => { hook[key] = value; }) });
    const fallback = index === 0 ? '' : 'Leer: wie beim ersten Aufhänger.';
    box.append(el('summary', '', 'Bearbeiten'), input('name', 'Interner Name'),
        input('heading', 'Überschrift (Hook)', 'text', fallback), input('intro', 'Einleitung (Story)', 'long', fallback), actions(ctx, hook, index, count));
    return box;
}

function actions(ctx, hook, index, count) {
    const row = el('div', 'funnel-actions');
    const act = (text, label, action, disabled) => {
        const node = button(text, 'button button-secondary', () => ctx.edit(action, true));
        node.setAttribute('aria-label', label);
        node.disabled = disabled;
        return node;
    };
    row.append(act('Nach oben', `„${hook.name}“ nach oben schieben`, () => moveHook(ctx.funnel, index, -1), index === 0),
        act('Nach unten', `„${hook.name}“ nach unten schieben`, () => moveHook(ctx.funnel, index, 1), index === count - 1),
        act('Entfernen', `„${hook.name}“ entfernen`, () => removeHook(ctx.funnel, hook.id), count === 1));
    const wrap = el('div', 'funnel-item');
    wrap.append(row, el('p', 'general-hint', 'Beim Entfernen zählen die bisherigen Zahlen für den ersten Aufhänger.'));
    return wrap;
}
