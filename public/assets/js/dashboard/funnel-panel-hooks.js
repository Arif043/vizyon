/** The "Aufhänger" step: one compact row per hook with its numbers and temperature; editing unfolds. */
import { button, el, field, number } from './funnel-dom.js';
import { contentPart } from './funnel-hook-content.js';
import { SAMPLE } from './funnel-flow.js';
import { MAX_HOOKS, TEMPERATURES, addHook, bestHook, enough, hookNumbers, moveHook, removeHook, temperatureName } from './funnel-hooks.js';
import { nodeOf } from './funnel-model.js';

/** Hooks whose editor is open, so it stays open when the panel is drawn again. */
const unfolded = new Set();

/** Opens the editor of one hook the next time the panel is drawn. */
export const unfold = id => unfolded.add(id);

/** The parts of the panel. */
export function hooksPart(ctx) {
    const rows = hookNumbers(ctx.funnel, ctx.source);
    const best = bestHook(rows);
    const list = el('ol', 'funnel-items');
    list.append(...rows.map((row, index) => item(ctx, row, index, rows.length, best)));
    const add = button('Aufhänger hinzufügen', 'button button-secondary', () => ctx.edit(() => addHook(ctx.funnel), true));
    add.disabled = rows.length >= MAX_HOOKS;
    const traced = nodeOf(ctx.funnel, ctx.source);
    return [el('p', 'general-hint', 'Womit du draußen auf das Angebot aufmerksam machst. Jeder Aufhänger hat einen eigenen Link; für Kampagnen hängst du &utm_source=… an.'),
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
    head.append(el('strong', '', hook.name), el('span', 'campaign-state', temperatureName(hook.temperature)));
    if (index === 0) head.append(el('span', 'campaign-state', 'Standard'));
    if (hook.id === best) head.append(el('span', 'campaign-state', 'Beste Eintragungsrate'));
    else if (count > 1 && !enough(row)) head.append(el('span', 'general-hint', 'noch zu wenig Daten'));
    entry.append(head, el('p', 'general-hint', figures(row)), editor(ctx, hook, index, count));
    return entry;
}

/** The numbers of one hook in a line; a bridge page comes first. */
export function figures(row) {
    const rate = row.rate === null ? '' : ` (${number(row.rate)} %)`;
    const bridge = row.hook.bridge || row.bridgeViews ? `Brückenseite: ${number(row.bridgeViews)} Aufrufe, ${number(row.bridgeClicks)} weiter · ` : '';
    return `${bridge}${number(row.views)} Aufrufe · ${number(row.requests)} eingetragen${rate} · ${number(row.confirmations)} bestätigt · ${number(row.nextSteps)} Ziel`;
}

function copying(text, label, name) {
    const status = el('span', 'general-hint');
    status.setAttribute('role', 'status');
    const copy = button(label, 'button button-quiet', async () => {
        try { await navigator.clipboard.writeText(text()); status.textContent = 'Kopiert.'; }
        catch { status.textContent = 'Kopieren nicht möglich. Bitte markieren und kopieren.'; }
    });
    copy.setAttribute('aria-label', `${label} von „${name}“`);
    return [copy, status];
}

function address(hook) {
    const missing = hook.bridge ? 'Die Adresse der Brückenseite erscheint nach dem Speichern.' : 'Keine Adresse: dafür braucht es eine eigene Seite und WEBSITE_ORIGIN.';
    if (!hook.url) return [el('p', 'general-hint', hook.fresh ? 'Die Adresse erscheint nach dem Speichern.' : missing)];
    const title = el('p', 'general-hint', hook.bridge ? 'Link für draußen (Brückenseite)' : 'Link für draußen');
    return [title, el('p', 'funnel-link-url', hook.url), ...copying(() => hook.url, 'Adresse kopieren', hook.name)];
}

function editor(ctx, hook, index, count) {
    const box = el('details', 'funnel-details');
    const keys = ['name', 'heading', 'intro', 'channelText', 'temperature', 'bridge'];
    const invalid = Object.keys(ctx.errors).some(key => key.startsWith(`optin.hooks.${index}.values.`));
    box.open = unfolded.has(hook.id) || Boolean(hook.fresh) || invalid || keys.some(key => ctx.errors[`optin.hooks.${index}.${key}`]);
    box.addEventListener('toggle', () => (box.open ? unfolded.add(hook.id) : unfolded.delete(hook.id)));
    const summary = el('summary', '', 'Bearbeiten');
    summary.setAttribute('aria-label', `„${hook.name}“ bearbeiten`);
    box.append(summary, ...address(hook), ...fields(ctx, hook, index), actions(ctx, hook, index, count));
    return box;
}

function fields(ctx, hook, index) {
    const input = (key, label, options = {}) => field(`funnel-field-hook-${hook.id}-${key}`, label, {
        value: hook[key], error: ctx.errors[`optin.hooks.${index}.${key}`], ...options,
        change: value => ctx.edit(() => { hook[key] = value; }, options.kind === 'select'),
    });
    const fallback = index === 0 ? '' : 'Leer: wie beim ersten Aufhänger.';
    const help = TEMPERATURES.find(([key]) => key === (hook.temperature ?? ''))?.[2];
    const pages = [['', 'Keine: direkt zum Formular'], ...(ctx.funnel.bridgeChoices ?? []).map(page => [page.key, `${page.label} (${page.path})`])];
    return [el('h4', 'funnel-subheading', 'Draußen'),
        input('name', 'Interner Name'),
        input('channelText', 'Text draußen (Anzeige, Beitrag oder E-Mail)', { kind: 'long' }),
        ...copying(() => hook.channelText ?? '', 'Text kopieren', hook.name),
        input('temperature', 'Temperatur', { kind: 'select', choices: TEMPERATURES.map(([key, name]) => [key, name]), hint: help }),
        input('bridge', 'Brückenseite', { kind: 'select', choices: pages, hint: 'Seite oder Blogbeitrag, der vor dem Formular aufwärmt. Die Vorlage muss den Funnel-Baustein einbinden.' }),
        el('h4', 'funnel-subheading', 'Auf der Seite'),
        ...contentPart(ctx, hook, index, () => [input('heading', 'Überschrift auf der Eintragungsseite', { hint: fallback }),
            input('intro', 'Einleitung (Story) auf der Eintragungsseite', { kind: 'long', hint: fallback })])];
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
