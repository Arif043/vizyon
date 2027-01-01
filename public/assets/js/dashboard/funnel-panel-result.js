/** The "Ergebnis" panel: does the funnel pay for itself, per source and hook, and the costs behind it. */
import { el, number } from './funnel-dom.js';
import { hooksOf } from './funnel-hooks.js';
import { money, reason, verdictBadge } from './funnel-money.js';
import { ofType } from './funnel-model.js';
import { costForm } from './funnel-panel-costs.js';

/** Figures of the period, comparison by source and hook, then the form. */
export function resultPanel(ctx) {
    const economics = ctx.funnel.economics;
    const { summary } = economics;
    const head = el('div', 'funnel-item-head');
    head.append(verdictBadge(summary.verdict), el('span', '', reason(summary, economics)));
    const note = economics.estimated
        ? 'Schätzung: Kunden = erreichte Ziele × Abschlussquote, Umsatz = Kunden × Auftragswert. Noch keine echten Aufträge.'
        : 'Kunden und Umsatz stammen aus den erfassten Aufträgen.';
    const sources = ofType(ctx.funnel, 'source').map(node => [node.title, economics.sources[node.id]]);
    const hooks = hooksOf(ctx.funnel).map(hook => [hook.name, economics.hooks[hook.id]]);
    return [head, el('p', 'general-hint', note), figures(summary, economics.currency),
        ...group('Je Quelle', sources, economics), ...group('Je Aufhänger', hooks, economics), ...costForm(ctx)];
}

function figures(row, currency) {
    const list = el('dl', 'funnel-hook-numbers');
    const limit = row.goalOk === null || row.goalOk === undefined ? '' : row.goalOk ? ' (unter 100)' : ' (über 100)';
    for (const [term, value] of [['Kosten im Zeitraum', money(row.cost, currency)], ['je Kontakt', money(row.perContact, currency)],
        ['je bestätigtem Kontakt', money(row.perConfirmed, currency)], ['je Anfrage/Termin', money(row.perGoal, currency) + limit],
        ['Kunden', number(row.customers)], ['Kosten je Kunde', money(row.cpa, currency)],
        ['Umsatz je Kunde', money(row.aov, currency)], ['Umsatz', money(row.revenue, currency)]]) {
        const box = el('div');
        box.append(el('dt', '', term), el('dd', '', value));
        list.append(box);
    }
    return list;
}

/** Rows that have costs or contacts; without any there is nothing to compare. */
function group(title, entries, economics) {
    const used = entries.filter(([, row]) => row && (row.cost > 0 || row.contacts > 0 || row.goals > 0));
    if (!used.length) return [];
    const list = el('ul', 'funnel-items');
    list.append(...used.map(([name, row]) => {
        const item = el('li', 'funnel-item');
        const head = el('div', 'funnel-item-head');
        head.append(el('strong', '', name), verdictBadge(row.verdict));
        item.append(head, el('p', 'general-hint', line(row, economics.currency)));
        return item;
    }));
    return [el('h4', '', title), list];
}

function line(row, currency) {
    return `Kosten ${money(row.cost, currency)} · je Kontakt ${money(row.perContact, currency)} · je Anfrage ${money(row.perGoal, currency)}`
        + ` · je Kunde ${money(row.cpa, currency)} · Umsatz je Kunde ${money(row.aov, currency)}`;
}
