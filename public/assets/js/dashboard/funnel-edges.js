/** Connections of the funnel diagram: one curve per connection, as thick as the people it carries. */
import { scale } from './funnel-external.js';
import { edgeKey, edgeStat } from './funnel-flow.js';
import { nodeOf } from './funnel-rules.js';

const SVG = 'http://www.w3.org/2000/svg';
const THIN = 2;
const THICK = 30;

/** Create an element with a class and text. */
export function el(tag, className = '', text = '') {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (text !== '') element.textContent = text;
    return element;
}

/** Format a count or a rate the German way. */
export function number(value) {
    return value.toLocaleString('de-DE');
}

/** Draw all connections and their labels into the plane. */
export function drawEdges(plane, funnel, view) {
    const svg = plane.querySelector('.funnel-edges');
    const labels = plane.querySelector('.funnel-labels');
    svg.replaceChildren();
    labels.replaceChildren();
    for (const edge of funnel.edges) {
        const points = anchors(plane, funnel, edge);
        if (!points) continue;
        const stat = edgeStat(funnel, view.totals, edge);
        svg.append(curve(points, edge, stat, scale(funnel, view.totals, nodeOf(funnel, edge.to).type), view));
        if (stat) labels.append(label(points, edge, stat, view));
    }
}

function anchors(plane, funnel, edge) {
    const a = box(plane, edge.from);
    const b = box(plane, edge.to);
    if (!a || !b) return null;
    if (nodeOf(funnel, edge.from).type !== 'magnet') return { x1: a.x + a.w, y1: a.y + a.h / 2, x2: b.x, y2: b.y + b.h / 2, upright: false };
    const above = a.y < b.y;
    return { x1: a.x + a.w / 2, y1: above ? a.y + a.h : a.y, x2: b.x + b.w / 2, y2: above ? b.y : b.y + b.h, upright: true };
}

function box(plane, id) {
    const node = plane.querySelector(`.funnel-node[data-id="${CSS.escape(id)}"]`);
    return node ? { x: node.offsetLeft, y: node.offsetTop, w: node.offsetWidth, h: node.offsetHeight } : null;
}

function curve(points, edge, stat, most, view) {
    const { x1, y1, x2, y2, upright } = points;
    const bend = Math.max(40, Math.abs(upright ? y2 - y1 : x2 - x1) / 2);
    const path = document.createElementNS(SVG, 'path');
    const d = upright
        ? `M ${x1} ${y1} C ${x1} ${y1 + Math.sign(y2 - y1) * bend}, ${x2} ${y2 - Math.sign(y2 - y1) * bend}, ${x2} ${y2}`
        : `M ${x1} ${y1} C ${x1 + bend} ${y1}, ${x2 - bend} ${y2}, ${x2} ${y2}`;
    path.setAttribute('d', d);
    path.setAttribute('stroke-width', String(stat ? THIN + (THICK - THIN) * stat.count / most : THIN));
    path.setAttribute('class', state(edge, stat, view));
    return path;
}

function state(edge, stat, view) {
    if (!stat) return 'funnel-edge funnel-edge-attached';
    if (edgeKey(edge) === view.bottleneck) return 'funnel-edge funnel-edge-bottleneck';
    return stat.count === 0 ? 'funnel-edge funnel-edge-idle' : 'funnel-edge';
}

function label(points, edge, stat, view) {
    const weak = edgeKey(edge) === view.bottleneck;
    const item = el('div', weak ? 'funnel-edge-label funnel-edge-label-bottleneck' : 'funnel-edge-label');
    item.style.setProperty('--x', `${(points.x1 + points.x2) / 2}px`);
    item.style.setProperty('--y', `${(points.y1 + points.y2) / 2}px`);
    item.append(el('strong', '', stat.rate === null ? number(stat.count) : `${number(stat.rate)} %`));
    if (stat.rate !== null && stat.lost > 0) item.append(el('span', '', `−${number(stat.lost)}`));
    if (weak) item.append(el('span', 'funnel-edge-flag', 'Engpass'));
    return item;
}
