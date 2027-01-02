/** The data of one variant: internal name, the text used outside, temperature, link and removal. */
import { button, el, field } from './funnel-dom.js';
import { TEMPERATURES } from './funnel-hooks.js';

function copying(text, label, name) {
    const status = el('span', 'general-hint');
    status.setAttribute('role', 'status');
    const copy = button(label, 'button button-secondary', async () => {
        try { await navigator.clipboard.writeText(text()); status.textContent = 'Kopiert.'; }
        catch { status.textContent = 'Kopieren nicht möglich. Bitte markieren und kopieren.'; }
    });
    copy.setAttribute('aria-label', `${label} von „${name}“`);
    return [copy, status];
}

function address(hook) {
    if (!hook.url) return [el('p', 'general-hint', hook.fresh ? 'Die Adresse erscheint nach dem Speichern.' : 'Keine Adresse: dafür braucht es eine eigene Seite und WEBSITE_ORIGIN.')];
    const title = el('p', 'general-hint', 'Link für draußen; für Kampagnen hängst du &utm_source=… an.');
    return [title, el('p', 'funnel-link-url', hook.url), ...copying(() => hook.url, 'Adresse kopieren', hook.name)];
}

function inputs(ctx, hook, index) {
    const input = (key, label, options = {}) => field(`funnel-field-hook-${hook.id}-${key}`, label, {
        value: hook[key], error: ctx.errors[`optin.hooks.${index}.${key}`], ...options,
        change: value => {
            ctx.edit(() => { hook[key] = value; }, options.kind === 'select');
            if (key === 'name' && index) ctx.renamed?.(hook);
        },
    });
    const help = TEMPERATURES.find(([key]) => key === (hook.temperature ?? ''))?.[2];
    return [input('name', 'Interner Name'),
        input('channelText', 'Text draußen (Anzeige, Beitrag oder E-Mail)', { kind: 'long' }),
        ...copying(() => hook.channelText ?? '', 'Text kopieren', hook.name),
        input('temperature', 'Temperatur', { kind: 'select', choices: TEMPERATURES.map(([key, name]) => [key, name]), hint: help })];
}

function removal(hook, remove) {
    const node = button('Variante löschen', 'button button-secondary', remove);
    node.setAttribute('aria-label', `Variante „${hook.name}“ löschen`);
    return [node, el('p', 'general-hint', 'Wirkt beim Speichern; die bisherigen Zahlen zählen dann für Standard.')];
}

/** `index` 0 is the standard, which cannot be removed. */
export function hookFields(ctx, hook, index, remove) {
    return [...inputs(ctx, hook, index), ...address(hook), ...(index ? removal(hook, remove) : [])];
}
