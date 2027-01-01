/** The form for value per customer and advertising costs; its draft lives on the funnel view until it is saved. */
import { button, el, field } from './funnel-dom.js';
import { hooksOf } from './funnel-hooks.js';
import { ofType } from './funnel-model.js';

const BASES = [['booking', 'Gebuchter Termin'], ['click', 'Klick auf „Weiter zum Ziel“']];

/** The entries as the form edits them. */
export function draftOf(economics) {
    const { basis, value, rate } = economics.settings;
    return { revision: economics.revision, basis, value: value ?? '', rate: rate ?? '', costs: economics.costs.map(cost => ({ ...cost })) };
}

/** A new cost entry for the last 30 days. */
export function newCost(today = new Date()) {
    const day = date => date.toISOString().slice(0, 10);
    return { source: '', hook: '', amount: '', from: day(new Date(today.getTime() - 29 * 86400000)), to: day(today), note: '' };
}

/** The parts of the form, with its own save button and result. */
export function costForm(ctx) {
    const state = ctx.money();
    const { draft, errors } = state;
    const input = (id, label, target, key, options = {}) => field(`funnel-money-${id}`, label, {
        value: target[key], error: errors[options.path ?? key], ...options,
        change: value => { target[key] = value; ctx.touch(); },
    });
    const list = el('ol', 'funnel-items');
    list.append(...draft.costs.map((cost, index) => entry(ctx, input, cost, index)));
    const add = button('Kosten hinzufügen', 'button button-secondary', () => { draft.costs.push(newCost()); ctx.touch(true); });
    const empty = draft.costs.length ? [] : [el('p', 'general-hint', 'Noch keine Kosten erfasst. Füge hinzu, was du für Anzeigen oder Beiträge ausgegeben hast.')];
    return [el('h4', '', 'Was ein Kunde wert ist'),
        input('basis', 'Ziel, das zählt', draft, 'basis', { kind: 'select', choices: BASES }),
        input('value', 'Durchschnittlicher Auftragswert in Euro', draft, 'value'),
        input('rate', 'Abschlussquote in Prozent', draft, 'rate', { hint: 'So viele von 100 Gesprächen werden ein Auftrag.' }),
        el('h4', '', 'Kosten'), ...empty, list, add,
        ...(errors.costs ? [el('p', 'field-error', errors.costs)] : []), ...save(ctx, state)];
}

function entry(ctx, input, cost, index) {
    const item = el('li', 'funnel-item');
    const own = (key, label, options = {}) => input(`${index}-${key}`, label, cost, key, { path: `costs.${index}.${key}`, ...options });
    const sources = [['', 'Alle Quellen zusammen'], ...ofType(ctx.funnel, 'source').map(node => [node.id, node.title])];
    const hooks = [['', 'Kein bestimmter Aufhänger'], ...hooksOf(ctx.funnel).filter(hook => !hook.fresh).map(hook => [hook.id, hook.name])];
    const remove = button('Eintrag entfernen', 'button button-quiet', () => { ctx.money().draft.costs.splice(index, 1); ctx.touch(true); });
    remove.setAttribute('aria-label', `Kosteneintrag ${index + 1} entfernen`);
    item.append(own('amount', 'Betrag in Euro'), own('from', 'Von', { kind: 'date' }), own('to', 'Bis', { kind: 'date' }),
        own('source', 'Quelle', { kind: 'select', choices: sources }), own('hook', 'Aufhänger', { kind: 'select', choices: hooks }),
        own('note', 'Notiz'), remove);
    return item;
}

function save(ctx, state) {
    const label = state.busy ? 'Wird gespeichert …' : state.failed ? 'Erneut versuchen' : 'Kosten speichern';
    const submit = button(label, 'button button-primary', () => ctx.saveMoney());
    submit.disabled = state.busy;
    const result = el('p', state.failed ? 'field-error' : 'general-hint', state.message);
    result.setAttribute('role', state.failed ? 'alert' : 'status');
    return [submit, result];
}
