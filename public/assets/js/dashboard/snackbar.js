/** Presents non-critical action feedback without moving focus or obscuring errors. */
export class Snackbars {
    constructor(root, clock = {
        setTimeout: (callback, delay) => globalThis.setTimeout(callback, delay),
        clearTimeout: id => globalThis.clearTimeout(id), now: () => Date.now(),
    }) {
        this.root = root; this.home = root.parentElement; this.document = root.ownerDocument; this.clock = clock;
        this.message = root.querySelector('[data-snackbar-message]'); this.queue = []; this.enabled = false;
        this.events = new AbortController(); const options = { signal: this.events.signal };
        root.querySelector('button').addEventListener('click', () => this.dismiss(), options);
        root.addEventListener('pointerenter', () => { this.hovered = true; this.pause(); }, options);
        root.addEventListener('pointerleave', () => { this.hovered = false; this.resume(); }, options);
        root.addEventListener('focusin', () => this.pause(), options);
        root.addEventListener('focusout', event => { if (!root.contains(event.relatedTarget)) queueMicrotask(() => this.resume()); }, options);
        this.document.addEventListener('visibilitychange', () => this.document.hidden ? this.pause() : this.resume(), options);
        this.document.addEventListener('focusin', event => { if (!root.contains(event.target)) this.returnFocus = event.target; }, options);
        this.document.addEventListener('close', () => { if (this.current) this.place(); }, { ...options, capture: true });
        const Observer = this.document.defaultView?.MutationObserver;
        if (Observer) {
            this.dialogObserver = new Observer(changes => { if (this.current && changes.some(change => change.target.tagName === 'DIALOG')) this.place(); });
            this.dialogObserver.observe(this.document.documentElement, { subtree: true, attributes: true, attributeFilter: ['open'] });
        }
    }
    enable(enabled) { this.enabled = enabled; if (!enabled) this.clear(); }
    show(message) {
        if (!this.enabled || !message || message === this.current || this.queue.includes(message)) return;
        this.queue = [...this.queue.slice(-2), message];
        if (!this.current) this.next();
    }
    next() {
        this.current = this.queue.shift();
        if (!this.current) return this.hide();
        if (!this.root.contains(this.document.activeElement)) this.returnFocus = this.document.activeElement;
        this.message.textContent = this.current; this.root.hidden = false;
        this.remaining = 3000; this.place(); this.resume();
    }
    place() {
        const dialogs = [...this.document.querySelectorAll('dialog[open]')];
        const parent = dialogs.at(-1) || this.home;
        if (this.root.parentElement !== parent) parent.append(this.root);
        this.root.showPopover?.();
    }
    pause() {
        if (this.timer === undefined) return;
        this.clock.clearTimeout(this.timer); this.timer = undefined;
        this.remaining = Math.max(0, this.remaining - (this.clock.now() - this.started));
    }
    resume() {
        if (!this.current || this.closing || this.timer !== undefined || this.hovered || this.document.hidden || this.root.contains(this.document.activeElement)) return;
        this.started = this.clock.now();
        this.timer = this.clock.setTimeout(() => { this.timer = undefined; this.dismiss(); }, this.remaining);
    }
    dismiss() {
        if (!this.current || this.closing) return;
        const focused = this.root.contains(this.document.activeElement); const target = this.returnFocus;
        const sequence = this.motion = (this.motion || 0) + 1;
        this.pause(); this.closing = true; this.root.dataset.closing = 'true';
        const finish = () => {
            if (sequence !== this.motion) return;
            const restoreFocus = focused && this.root.contains(this.document.activeElement);
            this.closing = false; this.root.hidePopover?.(); this.root.hidden = true; delete this.root.dataset.closing;
            this.next();
            if (restoreFocus && !this.current) (target?.isConnected ? target : this.document.querySelector('#area-title'))?.focus({ preventScroll: true });
        };
        const animations = this.root.getAnimations?.() || [];
        if (animations.length) Promise.allSettled(animations.map(animation => animation.finished)).then(finish);
        else finish();
    }
    hide() {
        this.motion = (this.motion || 0) + 1; this.closing = false;
        for (const animation of this.root.getAnimations?.() || []) animation.cancel();
        delete this.root.dataset.closing; this.root.hidePopover?.(); this.root.hidden = true; this.message.textContent = '';
    }
    clear() {
        this.pause(); this.queue = []; this.current = null; this.returnFocus = null; this.hovered = false;
        this.hide(); this.home.append(this.root);
    }
    destroy() { this.clear(); this.events.abort(); this.dialogObserver?.disconnect(); }
}

let active;
/** Shared action notifier; importing it has no DOM side effects. */
export const snackbar = {
    mount(root) { active?.destroy(); active = root ? new Snackbars(root) : undefined; },
    show(message, source) {
        if (active?.enabled) source?.setAttribute('aria-live', 'off');
        active?.show(message);
    },
    enable(enabled) { active?.enable(enabled); },
    destroy() { active?.destroy(); active = undefined; },
};
