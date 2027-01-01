/** Funnel diagram: steps as movable cards on a free plane, connected by click on a card's port. */
import { drawEdges, el, number } from './funnel-edges.js';
import { EXTERNAL, details, missing } from './funnel-external.js';
import { TYPES, canConnect, connects, draft, nodeOf, typeLabel } from './funnel-rules.js';
import { FunnelViewport } from './funnel-viewport.js';

const MARGIN = 240;
const NUDGE = 16;
const SLACK = 4;
const READABLE = 0.8;
const ARROWS = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };

export class FunnelCanvas {
    #root; #plane; #nodes; #on; #funnel = null; #view = null; #drag = null; #from = ''; #moved = false; #viewport; #fitted = '';

    /** Bind the diagram; `on` receives select, connect, moved and status. */
    constructor(root, on) {
        this.#root = root;
        this.#plane = root.querySelector('.funnel-plane');
        this.#nodes = root.querySelector('.funnel-nodes');
        this.#on = on;
        this.#viewport = new FunnelViewport(root, this.#plane, root.querySelector('.funnel-controls'));
        // Cards have no size while the tab is hidden; the connections are drawn again once it shows.
        if (typeof ResizeObserver === 'function') new ResizeObserver(() => this.#funnel && drawEdges(this.#plane, this.#funnel, this.#view)).observe(root);
        this.#nodes.addEventListener('pointerdown', event => this.#down(event));
        this.#nodes.addEventListener('pointermove', event => this.#move(event));
        this.#nodes.addEventListener('pointerup', () => this.#drop());
        this.#nodes.addEventListener('pointercancel', () => this.#drop());
        this.#root.addEventListener('click', event => this.#click(event));
        this.#root.addEventListener('keydown', event => this.#key(event));
    }

    /** Show a funnel with its numbers, warnings and selection. */
    render(funnel, view) {
        this.#funnel = funnel;
        this.#view = view;
        this.#nodes.replaceChildren(...funnel.nodes.map(node => this.#card(node)));
        this.#size();
        this.#mark();
        drawEdges(this.#plane, funnel, view);
        // A funnel opens with all its steps in view; after that the view stays where the user put it.
        if (this.#fitted !== funnel.id && this.#viewport.fit(READABLE)) this.#fitted = funnel.id;
    }

    /** Move keyboard focus to a step. */
    focus(id) {
        this.#nodes.querySelector(`[data-id="${CSS.escape(id)}"] .funnel-node-main`)?.focus();
    }

    #card(node) {
        const card = el('div', 'funnel-node');
        const count = this.#view.totals[node.id] ?? 0;
        card.dataset.id = node.id;
        card.dataset.type = node.type;
        if (draft(this.#funnel, node)) card.dataset.draft = '';
        if (node.id === this.#view.selected) card.dataset.selected = '';
        if (this.#view.source && node.type !== 'magnet' && !EXTERNAL.has(node.type) && count === 0) card.dataset.dim = '';
        this.#place(card, node);
        card.append(this.#main(node, count));
        if (connects(node)) card.append(this.#port(node));
        return card;
    }

    #main(node, count) {
        const main = el('button', 'funnel-node-main');
        main.type = 'button';
        main.append(el('span', 'funnel-node-type', typeLabel(this.#funnel, node)), el('strong', '', node.title));
        if (node.type !== 'magnet') main.append(this.#count(node, count));
        const more = !this.#view.source && details(this.#funnel, node);
        if (more) main.append(el('span', 'funnel-node-type', more));
        const issue = this.#view.issues.byNode[node.id]?.[0];
        if (issue) main.append(el('span', 'funnel-node-issue', issue));
        return main;
    }

    #count(node, count) {
        const line = el('span', 'funnel-node-count');
        const gap = missing(this.#funnel, node, this.#view);
        if (gap) line.append(gap);
        else line.append(el('b', '', number(count)), ` ${TYPES[node.type].count}`);
        if (node.type === 'goal') line.append(` · ${number(this.#view.booked)} gebucht`);
        return line;
    }

    #port(node) {
        const port = el('button', 'funnel-node-port', '+');
        port.type = 'button';
        port.setAttribute('aria-label', `„${node.title}“ mit dem nächsten Schritt verbinden`);
        port.setAttribute('aria-pressed', String(node.id === this.#from));
        return port;
    }

    #place(card, node) {
        card.style.setProperty('--x', `${node.x}px`);
        card.style.setProperty('--y', `${node.y}px`);
    }

    #size() {
        this.#plane.style.setProperty('--w', `${Math.max(...this.#funnel.nodes.map(node => node.x), 0) + MARGIN * 2}px`);
        this.#plane.style.setProperty('--h', `${Math.max(...this.#funnel.nodes.map(node => node.y), 0) + MARGIN}px`);
    }

    #mark() {
        const from = nodeOf(this.#funnel, this.#from);
        this.#root.toggleAttribute('data-connecting', Boolean(from));
        for (const card of this.#nodes.children) {
            card.toggleAttribute('data-target', Boolean(from) && canConnect(this.#funnel, from, nodeOf(this.#funnel, card.dataset.id)));
            card.querySelector('.funnel-node-port')?.setAttribute('aria-pressed', String(card.dataset.id === this.#from));
        }
    }

    #connect(id) {
        this.#from = this.#from === id ? '' : id;
        this.#mark();
        const from = nodeOf(this.#funnel, this.#from);
        const open = from && this.#nodes.querySelector('[data-target]');
        this.#on.status(!from ? '' : open ? `Wähle den nächsten Schritt für „${from.title}“. Escape bricht ab.` : `„${from.title}“ kann mit keinem vorhandenen Schritt verbunden werden. Füge zuerst einen passenden Schritt hinzu.`);
    }

    #down(event) {
        const card = event.target.closest('.funnel-node');
        if (!card || event.target.closest('.funnel-node-port') || event.button > 0) return;
        const node = nodeOf(this.#funnel, card.dataset.id);
        this.#drag = { card, node, startX: event.clientX, startY: event.clientY, x: node.x, y: node.y };
        this.#moved = false;
        card.setPointerCapture(event.pointerId);
    }

    #move(event) {
        if (!this.#drag) return;
        const dx = event.clientX - this.#drag.startX;
        const dy = event.clientY - this.#drag.startY;
        if (!this.#moved && Math.hypot(dx, dy) < SLACK) return;
        this.#moved = true;
        this.#shift(this.#drag.card, this.#drag.node, this.#drag.x + dx / this.#viewport.scale, this.#drag.y + dy / this.#viewport.scale);
    }

    #drop() {
        if (this.#drag && this.#moved) this.#on.moved();
        this.#drag = null;
    }

    #shift(card, node, x, y) {
        node.x = Math.max(0, Math.round(x));
        node.y = Math.max(0, Math.round(y));
        this.#place(card, node);
        this.#size();
        drawEdges(this.#plane, this.#funnel, this.#view);
    }

    #click(event) {
        const card = event.target.closest('.funnel-node');
        if (this.#moved) { this.#moved = false; return; }
        if (!card) return;
        if (event.target.closest('.funnel-node-port')) return this.#connect(card.dataset.id);
        if (!this.#from) return this.#on.select(card.dataset.id);
        if (!card.hasAttribute('data-target')) return;
        const from = this.#from;
        this.#connect(from);
        this.#on.connect(from, card.dataset.id);
    }

    #key(event) {
        if (event.key === 'Escape' && this.#from) return this.#connect(this.#from);
        const card = event.target.closest?.('.funnel-node');
        const arrow = ARROWS[event.key];
        if (!card || !arrow || !event.altKey) return;
        event.preventDefault();
        const node = nodeOf(this.#funnel, card.dataset.id);
        this.#shift(card, node, node.x + arrow[0] * NUDGE, node.y + arrow[1] * NUDGE);
        this.#on.moved();
    }
}
