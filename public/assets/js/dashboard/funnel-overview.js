/** The card "Trichter": the stations as bars of people, the next step and the line of costs and verdict. */
import { el, link, number } from './funnel-dom.js';
import { money, reason, verdictBadge } from './funnel-money.js';
import { nextStep } from './funnel-next.js';
import { stations } from './funnel-stations.js';

const percent = rate => `${number(rate)} %`;

/** "40 % · Richtwert 20 %" with the colour of the judgement; the word says it too. */
function rate(result, unit = '') {
    if (result.rate === null || result.rate === undefined) return el('span', 'funnel-rate');
    const note = result.guide ? ` · Richtwert ${result.guide} %` : '';
    const line = el('span', 'funnel-rate', `${percent(result.rate)}${unit ? ` ${unit}` : ''}${note}`);
    if (!result.state) return line;
    line.setAttribute('data-state', result.state);
    line.append(el('span', 'sr-only', result.state === 'weak' ? ' (darunter)' : ' (erreicht)'));
    return line;
}

/** The bar is decoration only; anything above zero stays visible. */
function bar(count, first) {
    const node = el('progress', 'funnel-bar');
    node.setAttribute('max', '100');
    node.setAttribute('value', String(count ? Math.min(100, Math.max(2, count / (first || count) * 100)) : 0));
    node.setAttribute('aria-hidden', 'true');
    return node;
}

function row(item, first) {
    const entry = el('li', 'funnel-station');
    const value = el('span', 'funnel-station-count', item.count === null ? '–' : number(item.count));
    if (item.unit === 'gebucht') value.append(el('span', 'funnel-station-unit', ' gebucht'));
    const rates = el('span', 'funnel-station-rates');
    rates.append(rate(item, { 'der Käufer': 'der Käufer', gebucht: 'buchen' }[item.unit]));
    if (item.also) rates.append(rate(item.also, item.also.unit));
    entry.append(el('strong', 'funnel-station-name', item.label), bar(item.count, first), value, rates);
    return entry;
}

/** Fills the list with the stations. */
export function renderStations(list, funnel, source = '') {
    const found = stations(funnel, source);
    list.replaceChildren(...found.map(item => row(item, found[0].count)));
}

const target = step => (['shipping', 'ladder'].includes(step) ? `settings/${step}` : step);

/** The one hint below the stations; further missing things fold out. */
export function renderNext(box, funnel, options) {
    const next = nextStep(funnel, options);
    const hash = step => `#funnels/${funnel.id}/${target(step)}`;
    box.setAttribute('data-kind', next.kind);
    const text = el('p', 'funnel-next-text');
    text.append(el('strong', '', 'Nächster Schritt: '), el('span', '', next.text));
    const parts = [text];
    if (next.step) parts.push(link(next.action, hash(next.step), 'button button-secondary'));
    if (next.more.length) {
        const more = el('details', 'funnel-details funnel-next-more');
        more.append(el('summary', '', next.more.length === 1 ? '1 weiterer Hinweis' : `${next.more.length} weitere Hinweise`),
            ...next.more.map(item => (item.step ? link(item.text, hash(item.step), 'funnel-hint') : el('span', 'funnel-hint', item.text))));
        parts.push(more);
    }
    box.replaceChildren(...parts);
}

/** Cost of the period, the verdict and the way to the numbers behind it. */
export function renderCosts(line, funnel) {
    const { economics } = funnel;
    line.hidden = !economics;
    if (!economics) return;
    const { summary } = economics;
    const cost = el('span', '', 'Kosten im Zeitraum: ');
    cost.append(el('strong', '', summary.cost ? money(summary.cost, economics.currency) : '–'));
    const open = summary.verdict === 'nocost' ? 'Kosten erfassen' : 'Ergebnis ansehen';
    line.replaceChildren(cost, verdictBadge(summary.verdict), el('span', 'funnel-costs-reason', reason(summary, economics)),
        link(open, `#funnels/${funnel.id}/result`, 'funnel-quiet-link'));
}
