/** The steps of a funnel as an ordered list, for screens too narrow for the diagram. */
import { el, number } from './funnel-edges.js';
import { details, missing, scale } from './funnel-external.js';
import { edgeKey, edgeStat, order } from './funnel-flow.js';
import { TYPES, nodeOf, typeLabel } from './funnel-rules.js';

/** Fill the list: every step with its number and a bar, the loss between two steps above it. */
export function renderSteps(list, funnel, view) {
    list.replaceChildren(...order(funnel).map(node => item(funnel, node, view)));
}

function item(funnel, node, view) {
    const entry = el('li');
    const edge = funnel.edges.find(other => other.to === node.id && nodeOf(funnel, other.from).type !== 'source');
    const stat = edge ? edgeStat(funnel, view.totals, edge) : null;
    if (stat && stat.rate !== null) entry.append(drop(stat, edgeKey(edge) === view.bottleneck));
    entry.append(button(funnel, node, view));
    return entry;
}

function drop(stat, weak) {
    const text = stat.branch ? `${number(stat.rate)} % der Eingetragenen klicken das Angebot` : stat.external ? `${number(stat.rate)} % haben auch diese E-Mail bekommen`
        : `${number(stat.rate)} % gehen weiter, ${number(stat.lost)} springen ab${weak ? ' (Engpass)' : ''}`;
    return el('p', weak ? 'funnel-step-drop funnel-step-bottleneck' : 'funnel-step-drop', text);
}

function button(funnel, node, view) {
    const count = view.totals[node.id] ?? 0;
    const step = el('button', 'funnel-step');
    step.type = 'button';
    step.dataset.id = node.id;
    if (node.id === view.selected) step.setAttribute('aria-current', 'true');
    step.append(el('span', 'funnel-node-type', typeLabel(funnel, node)), el('strong', '', node.title));
    const gap = missing(funnel, node, view);
    if (gap) step.append(el('span', 'funnel-node-count', gap));
    else if (node.type !== 'magnet') step.append(el('span', 'funnel-node-count', `${number(count)} ${TYPES[node.type].count}`), bar(count / scale(funnel, view.totals, node.type)));
    const more = !view.source && details(funnel, node);
    if (more) step.append(el('span', 'funnel-node-type', more));
    const issue = view.issues.byNode[node.id]?.[0];
    if (issue) step.append(el('span', 'funnel-node-issue', issue));
    return step;
}

function bar(share) {
    const line = el('span', 'funnel-step-bar');
    line.style.setProperty('--share', String(share));
    return line;
}
