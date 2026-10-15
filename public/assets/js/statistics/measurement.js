export const VISIT_TIMEOUT = 30 * 60 * 1000;
export const IDLE_TIMEOUT = 60 * 1000;
export const identity = () => crypto.randomUUID().replaceAll('-', '');

/** A visit belongs to one tab and expires after thirty minutes without interaction. */
export class VisitSession {
    constructor(storage, key, now = () => Date.now(), createId = identity) {
        this.storage = storage; this.key = key; this.now = now; this.createId = createId;
    }
    touch() {
        let state = this.memory;
        try { state = JSON.parse(this.storage?.getItem(this.key) || 'null') || state; } catch {}
        const now = this.now();
        if (!state || !/^[a-f0-9]{32}$/.test(state.id) || !Number.isFinite(state.lastActivity)
            || now - state.lastActivity >= VISIT_TIMEOUT || now < state.lastActivity) state = { id: this.createId() };
        this.memory = { id: state.id, lastActivity: now };
        try { this.storage?.setItem(this.key, JSON.stringify(this.memory)); } catch {}
        return state.id;
    }
    clear() { this.memory = null; try { this.storage?.removeItem(this.key); } catch {} }
}

/** Measures only visible time, stopping sixty seconds after the last interaction. */
export class ActiveClock {
    constructor(now = () => performance.now(), visible = true) {
        this.now = now; this.visible = visible; this.total = 0; this.last = this.activityAt = now();
    }
    tick() {
        const now = this.now();
        if (this.visible) this.total += Math.max(0, Math.min(now, this.activityAt + IDLE_TIMEOUT) - this.last);
        this.last = now; return Math.min(86400000, Math.floor(this.total));
    }
    activity() { this.tick(); this.activityAt = this.now(); }
    visibility(visible) { this.tick(); this.visible = visible; }
}

/** Reports the deepest visible document boundary; short pages are fully seen. */
export function scrollDepth(top, viewport, height) {
    if (height <= viewport) return 100;
    return Math.round(Math.min(100, Math.max(0, ((top + viewport) / height) * 100)));
}
