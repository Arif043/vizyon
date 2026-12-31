/** The movable view onto the funnel plane: the wheel and a drag on free space move it, Ctrl or a pinch zooms, labels step and fit it. */
const MIN = 0.3;
const MAX = 2;
const STEP = 1.2;
const PAD = 32;
const LINE = 16;

export class FunnelViewport {
    #root; #plane; #zoom; #x = 0; #y = 0; #k = 1; #pan = null; #auto = true; #floor = MIN;

    /** Bind the diagram, its plane and the optional group of view labels (`data-view`: in, out, fit). */
    constructor(root, plane, controls = null) {
        this.#root = root;
        this.#plane = plane;
        this.#zoom = controls?.querySelector('.funnel-zoom') ?? null;
        root.addEventListener('wheel', event => this.#wheel(event), { passive: false });
        root.addEventListener('pointerdown', event => this.#down(event));
        root.addEventListener('pointermove', event => this.#move(event));
        root.addEventListener('pointerup', () => { this.#pan = null; root.removeAttribute('data-panning'); });
        root.addEventListener('pointercancel', () => { this.#pan = null; root.removeAttribute('data-panning'); });
        root.addEventListener('funnel:fit', () => this.fit());
        root.addEventListener('focusin', event => this.#reveal(event.target.closest?.('.funnel-node')));
        controls?.addEventListener('click', event => this.#press(event.target.closest?.('[data-view]')?.dataset.view));
        if (typeof ResizeObserver === 'function') new ResizeObserver(() => this.#auto && this.fit()).observe(root);
    }

    /** The current zoom factor; a card moved by n screen pixels moves n / scale on the plane. */
    get scale() {
        return this.#k;
    }

    /** Whether the view still follows the diagram, that is, nobody moved or zoomed it by hand. */
    get following() {
        return this.#auto;
    }

    /** Zoom by a factor around a point of the diagram, by default its centre. */
    zoom(factor, cx = this.#root.clientWidth / 2, cy = this.#root.clientHeight / 2) {
        const k = Math.min(MAX, Math.max(MIN, this.#k * factor));
        this.#x = cx - (cx - this.#x) * (k / this.#k);
        this.#y = cy - (cy - this.#y) * (k / this.#k);
        this.#k = k;
        this.#auto = false;
        this.#apply();
    }

    /** Show all steps, never larger than life and never smaller than `floor`; what does not fit then starts at the upper left. False while the diagram is not visible. */
    fit(floor = this.#floor) {
        this.#floor = floor;
        const cards = [...this.#plane.querySelectorAll('.funnel-node')];
        const width = this.#root.clientWidth; const height = this.#root.clientHeight;
        if (!cards.length || !width || !height) return false;
        const left = Math.min(...cards.map(card => card.offsetLeft)); const top = Math.min(...cards.map(card => card.offsetTop));
        const right = Math.max(...cards.map(card => card.offsetLeft + card.offsetWidth)); const bottom = Math.max(...cards.map(card => card.offsetTop + card.offsetHeight));
        const [above, below] = this.#insets();
        const room = Math.max(1, height - above - below);
        this.#k = Math.min(1, Math.max(floor, Math.min((width - PAD * 2) / (right - left), room / (bottom - top))));
        this.#x = Math.max(PAD, (width - (right - left) * this.#k) / 2) - left * this.#k;
        this.#y = above + Math.max(0, (room - (bottom - top) * this.#k) / 2) - top * this.#k;
        this.#auto = true;
        this.#apply();
        return true;
    }

    #insets() {
        const style = typeof getComputedStyle === 'function' ? getComputedStyle(this.#root) : null;
        const read = name => Number.parseFloat(style?.getPropertyValue(name)) || PAD;
        return [read('--funnel-inset-top'), read('--funnel-inset-bottom')];
    }

    #apply() {
        this.#root.style.setProperty('--px', `${Math.round(this.#x)}px`);
        this.#root.style.setProperty('--py', `${Math.round(this.#y)}px`);
        this.#root.style.setProperty('--k', String(Math.round(this.#k * 1000) / 1000));
        if (this.#zoom) this.#zoom.textContent = `${Math.round(this.#k * 100)} %`;
    }

    #press(action) {
        if (action === 'fit') this.fit(MIN);
        if (action === 'in') this.zoom(STEP);
        if (action === 'out') this.zoom(1 / STEP);
    }

    #wheel(event) {
        event.preventDefault();
        const unit = event.deltaMode === 1 ? LINE : 1;
        if (event.ctrlKey || event.metaKey) {
            const box = this.#root.getBoundingClientRect();
            return this.zoom(Math.exp(-event.deltaY * unit * 0.002), event.clientX - box.left, event.clientY - box.top);
        }
        this.#shift(-event.deltaX * unit, -event.deltaY * unit);
    }

    #shift(dx, dy) {
        this.#x += dx;
        this.#y += dy;
        this.#auto = false;
        this.#apply();
    }

    #down(event) {
        if (event.button > 0 || event.target.closest?.('.funnel-node, .funnel-controls')) return;
        event.preventDefault?.();
        this.#pan = { x: event.clientX, y: event.clientY };
        this.#root.setAttribute('data-panning', '');
        this.#root.setPointerCapture?.(event.pointerId);
    }

    #move(event) {
        if (!this.#pan) return;
        this.#shift(event.clientX - this.#pan.x, event.clientY - this.#pan.y);
        this.#pan = { x: event.clientX, y: event.clientY };
    }

    #reveal(card) {
        if (!card || this.#pan) return;
        const box = this.#root.getBoundingClientRect(); const own = card.getBoundingClientRect();
        const dx = own.left < box.left + PAD ? box.left + PAD - own.left : own.right > box.right - PAD ? box.right - PAD - own.right : 0;
        const dy = own.top < box.top + PAD ? box.top + PAD - own.top : own.bottom > box.bottom - PAD ? box.bottom - PAD - own.bottom : 0;
        if (dx || dy) this.#shift(dx, dy);
    }
}
