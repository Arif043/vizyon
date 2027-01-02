/** The landing page's comparison of all variants and the place of their tabs. */
import { el, number } from './funnel-dom.js';
import { SAMPLE } from './funnel-flow.js';
import { bestHook, enough, hookNumbers, temperatureName } from './funnel-hooks.js';
import { nodeOf } from './funnel-model.js';

/** Standard and every variant with their numbers, and how visitors without a variant link are spread. */
export function comparePanel(ctx) {
    const rows = hookNumbers(ctx.funnel, ctx.source);
    const best = bestHook(rows);
    const list = el('ol', 'funnel-items');
    list.append(...rows.map((row, index) => item(row, index, rows.length, best)));
    const traced = nodeOf(ctx.funnel, ctx.source);
    const few = rows.length > 1 && rows.filter(enough).length < 2;
    return [...(traced ? [el('p', 'general-hint', `Zahlen nur für die Quelle „${traced.title}“.`)] : []),
        ...(few ? [el('p', 'general-hint', `Noch zu wenig Daten für einen Vergleich: mindestens ${SAMPLE} Aufrufe je Variante.`)] : []),
        ...(ctx.errors['optin.hooks'] ? [el('p', 'field-error', ctx.errors['optin.hooks'])] : []),
        list, distribution(ctx)];
}

/** The tabs with the fields of the page; built by the page editor. */
export const variantsPanel = ctx => [ctx.variants];

function distribution(ctx) {
    const node = nodeOf(ctx.funnel, 'optin');
    const label = el('label', 'funnel-choice');
    const box = Object.assign(el('input'), { type: 'checkbox', id: 'funnel-hook-random', checked: node.settings.hookRandom === true });
    box.addEventListener('change', () => ctx.edit(() => { node.settings = { ...node.settings, hookRandom: box.checked }; }));
    label.append(box, el('span', '', 'Besucher ohne Aufhänger-Link zufällig verteilen'));
    return label;
}

function item(row, index, count, best) {
    const { hook } = row;
    const entry = el('li', 'funnel-item');
    const head = el('div', 'funnel-item-head');
    head.append(el('strong', '', index ? hook.name : `Standard: ${hook.name}`), el('span', 'campaign-state', temperatureName(hook.temperature)));
    if (hook.id === best) head.append(el('span', 'campaign-state', 'Beste Eintragungsrate'));
    else if (count > 1 && !enough(row)) head.append(el('span', 'general-hint', 'noch zu wenig Daten'));
    entry.append(head, figures(row));
    return entry;
}

function figures(row) {
    const list = el('dl', 'funnel-hook-numbers');
    for (const [term, value] of [['Aufrufe', number(row.views)], ['Eingetragen', number(row.requests)],
        ['Quote', row.rate === null ? '–' : `${number(row.rate)} %`], ['Bestätigt', number(row.confirmations)], ['Ziel', number(row.nextSteps)]]) {
        const box = el('div');
        box.append(el('dt', '', term), el('dd', '', value));
        list.append(box);
    }
    return list;
}
