import { ActiveClock, VisitSession, identity, scrollDepth, VISIT_TIMEOUT } from './measurement.js';

/** Collects only after explicit consent; transport failures remain visible and retryable. */
export class PageTracker {
    constructor(root, environment = window) {
        this.root = root; this.env = environment; this.doc = environment.document;
        this.key = `vizyon:statistics:${root.dataset.endpoint}`;
        let storage; try { storage = environment.sessionStorage; } catch {}
        this.storage = storage; this.session = new VisitSession(storage, this.key + ':visit');
        this.get = name => root.querySelector(`[data-statistics="${name}"]`);
        this.get('consent').addEventListener('change', () => this.consent(this.get('consent').checked));
        this.get('retry').addEventListener('click', () => this.send());
        this.env.addEventListener('vizyon:analytics-consent', event => this.consent(event.detail === true));
        this.doc.addEventListener('visibilitychange', () => this.visibility());
        this.env.addEventListener('pagehide', () => this.send(true));
        this.env.addEventListener('pageshow', () => this.visibility());
        for (const event of ['pointerdown', 'keydown', 'touchstart', 'scroll']) this.env.addEventListener(event, () => this.interact(), { passive: true });
        const blocked = environment.navigator.doNotTrack === '1' || environment.navigator.globalPrivacyControl === true;
        this.blocked = blocked; this.get('consent').disabled = blocked;
        let granted = false; try { granted = storage?.getItem(this.key + ':consent') === 'yes'; } catch {}
        if (blocked) this.status('Dein Browser hat die Statistikerfassung deaktiviert.');
        else if (granted || environment.vizyonAnalyticsConsent === true) this.consent(true);
    }
    consent(granted) {
        if (this.blocked) return;
        try { this.storage?.setItem(this.key + ':consent', granted ? 'yes' : 'no'); } catch {}
        this.get('consent').checked = granted;
        if (granted && !this.active) {
            this.active = true; this.newView();
            this.timer = this.env.setInterval(() => this.send(), 15000); this.send();
        } else if (!granted) {
            this.active = false; this.env.clearInterval(this.timer); this.session.clear();
            this.controller?.abort(); ++this.sequence;
            this.get('error').hidden = true; this.status('Statistik deaktiviert. Es werden keine weiteren Messdaten gesendet.');
        }
    }
    newView() {
        this.viewId = identity(); this.visitId = this.session.touch();
        this.clock = new ActiveClock(() => this.env.performance.now(), this.doc.visibilityState === 'visible');
        this.depth = 0; this.lastStored = this.lastInteraction = Date.now(); this.sent = ''; this.sequence = (this.sequence || 0) + 1;
    }
    interact() {
        if (!this.active || this.doc.visibilityState !== 'visible') return;
        if (Date.now() - this.lastInteraction >= VISIT_TIMEOUT) this.newView();
        this.lastInteraction = Date.now();
        if (this.lastInteraction - this.lastStored >= 1000) { this.session.touch(); this.lastStored = this.lastInteraction; }
        this.clock.activity();
        if (!this.scrollFrame) {
            this.scrollFrame = true;
            (this.env.requestAnimationFrame || (callback => callback()))(() => { this.scrollFrame = false; this.measureScroll(); });
        }
    }
    visibility() {
        if (!this.active) return;
        this.clock.visibility(this.doc.visibilityState === 'visible');
        if (this.doc.visibilityState === 'hidden') this.send(true);
    }
    measureScroll() {
        if (this.doc.visibilityState === 'visible') this.depth = Math.max(this.depth, scrollDepth(this.env.scrollY,
            this.env.innerHeight, Math.max(this.doc.documentElement.scrollHeight, this.doc.body?.scrollHeight || 0)));
    }
    payload() {
        this.measureScroll();
        return { token: this.root.dataset.token, viewId: this.viewId, visitId: this.visitId,
            activeMs: this.clock.tick(), scrollDepth: this.depth };
    }
    async send(beacon = false) {
        if (!this.active) return;
        const payload = JSON.stringify(this.payload());
        if (payload === this.sent) return;
        if (beacon && this.env.navigator.sendBeacon?.(this.root.dataset.endpoint, new Blob([payload], { type: 'application/json' }))) return;
        if (this.sending) return;
        const sequence = this.sequence; this.sending = true; this.controller = new AbortController();
        const timeout = this.env.setTimeout(() => this.controller.abort(), 10000);
        if (!this.sent || !this.get('error').hidden) this.status('Statistik wird übertragen …');
        this.get('error').hidden = true;
        try {
            const response = await this.env.fetch(this.root.dataset.endpoint, { method: 'POST', credentials: 'omit',
                headers: { 'Content-Type': 'application/json' }, body: payload, keepalive: true, signal: this.controller.signal });
            if (!response.ok) throw new Error('Statistik konnte nicht übertragen werden.');
            if (this.active && sequence === this.sequence) { this.sent = payload; this.status('Statistik aktiv. Nur diese Website erhält die Messdaten.'); }
        } catch {
            if (this.active && sequence === this.sequence) { this.status('Die Statistikerfassung ist vorübergehend unterbrochen.'); this.get('error').hidden = false; }
        } finally { this.env.clearTimeout(timeout); this.sending = false; }
    }
    status(message) { if (this.get('status').textContent !== message) this.get('status').textContent = message; }
}

if (typeof document !== 'undefined') {
    for (const root of document.querySelectorAll('[data-website-statistics]')) new PageTracker(root);
}
