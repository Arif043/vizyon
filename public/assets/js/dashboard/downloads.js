import { showLoading, hideLoading } from './loading-notice.js';
import { dialogs } from './action-dialog.js';
import { snackbar } from './snackbar.js';
import { OfferEditor } from './download-form.js';
import { ContactList } from './download-contacts.js';
import { Funnels } from './funnels.js';

/** Parses #downloads (the funnels), #downloads/files, #downloads/new, #downloads/newsletter, #downloads/<id> and #downloads/contacts. */
export function downloadRoute(hash) {
    if (hash === '#downloads/contacts') return { tab: 'contacts', id: '' };
    if (hash === '#downloads/files') return { tab: 'offers', id: '' };
    const match = /^#downloads\/(new|newsletter|[a-f0-9]{32})$/.exec(hash);
    return match ? { tab: 'offers', id: match[1] } : { tab: 'funnels', id: '' };
}

/** The funnel area: the funnels as diagrams, the lead magnets with a form, contacts with filter and export; loading, error with retry, empty and success states. */
export class Downloads {
    constructor(root, api) {
        this.root = root; this.api = api; this.generation = 0; this.saving = false; this.data = null; this.hash = '#downloads';
        this.get = key => root.querySelector(`#download-${key}`);
        this.offers = new OfferEditor(this); this.contacts = new ContactList(this); this.funnels = new Funnels(this.get('funnels'), api);
        this.get('retry').addEventListener('click', () => this.retry?.());
        this.get('reload').addEventListener('click', async () => { if (await this.allowLeave()) this.load(this.hash); });
        root.addEventListener('click', event => this.navigate(event));
    }
    get dirty() { return this.offers.dirty || this.funnels.dirty; }
    get busy() { return this.saving || this.funnels.saving; }
    async allowLeave() {
        if (this.busy || (this.dirty && !await dialogs.confirm('Ungespeicherte Änderungen verwerfen?')) || this.busy) return false;
        this.offers.dirty = false; this.funnels.discard(); return true;
    }
    async navigate(event) {
        const link = event.target.closest?.('a[data-download-link]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault(); if (!await this.allowLeave()) return;
        history.pushState(null, '', link.getAttribute('href'));
        if (this.data) this.show(location.hash, true); else this.load(location.hash);
    }
    async load(hash = location.hash) {
        if (this.saving || (this.dirty && !await this.allowLeave())) { history.replaceState(null, '', this.hash); return; }
        const generation = ++this.generation; this.retry = () => this.load(this.hash);
        this.hash = hash.startsWith('#downloads') ? hash : '#downloads'; this.begin('Funnels werden geladen …');
        try {
            const data = await this.api.request('/api/v1/admin/downloads');
            if (generation !== this.generation) return;
            this.data = data; this.finish(); this.warn(data.mail); await this.show(this.hash);
        } catch (error) {
            if (generation === this.generation) { this.finish(); this.hidePanels(); this.error(error); }
        }
    }
    show(hash, focus = false) {
        const route = downloadRoute(hash); this.hash = hash;
        for (const tab of ['funnels', 'offers', 'contacts']) {
            this.get(tab).hidden = tab !== route.tab;
            if (tab === route.tab) this.get(`tab-${tab}`).setAttribute('aria-current', 'page'); else this.get(`tab-${tab}`).removeAttribute('aria-current');
        }
        if (route.tab !== 'offers') return this[route.tab].load();
        this.offers.render(this.data, route.id);
        if (focus && route.id) this.get('title').focus();
    }
    warn(mail) {
        const warnings = [...(mail.configured ? [] : ['E-Mails gehen nicht hinaus: SMTP ist nicht eingerichtet (MAIL_SMTP_HOST in der .env).']),
            ...(mail.origin ? [] : ['Links in E-Mails fehlen: WEBSITE_ORIGIN ist nicht gesetzt.'])];
        if (warnings.length) warnings.push('Bis dahin können Besucher nur frei herunterladbare Dateien bekommen.');
        this.get('mail-warning').textContent = warnings.join(' '); this.get('mail-warning').hidden = warnings.length === 0;
    }
    hidePanels() { this.get('offers').hidden = this.get('contacts').hidden = this.get('funnels').hidden = true; }
    /** Sends one write; the answer is the complete fresh list of offers. Options: retry, fields, next. */
    async write(path, payload, message, options = {}) {
        if (this.saving) return;
        const generation = this.generation; this.saving = true; this.retry = options.retry; this.begin('Wird gespeichert …', true);
        try {
            const data = await this.api.request(`/api/v1/admin/downloads${path}`, payload, {}, 120000);
            if (generation !== this.generation) return;
            this.offers.dirty = false; options.fields?.({}); this.data = data;
            const next = options.next?.(data) ?? this.hash; history.replaceState(null, '', next);
            this.finish(); this.show(next);
            this.get('success').textContent = message; this.get('success').hidden = false; snackbar.show(message, this.get('success'));
        } catch (error) {
            if (error.code === 'invalid_csrf_token') await this.api.session().catch(() => {});
            if (generation === this.generation) { this.finish(); options.fields?.(error.fields || {}); this.error(error); }
        } finally { this.saving = false; }
    }
    begin(text, saving = false) {
        this.get('loading').textContent = text; showLoading(this.get('loading'), this.saving);
        this.get('error').hidden = this.get('success').hidden = true; this.root.setAttribute('aria-busy', 'true');
        this.offers.busy(true); if (!saving) this.hidePanels();
    }
    finish() { hideLoading(this.get('loading')); this.root.setAttribute('aria-busy', 'false'); this.offers.busy(false); }
    error(error) {
        this.get('error-message').textContent = error.message; this.get('error').hidden = false;
        this.get('retry').hidden = [403, 404, 409, 422].includes(error.status); this.get('reload').hidden = error.status !== 409; this.get('error').focus();
    }
    suspend() { ++this.generation; }
    reset() { ++this.generation; this.data = null; this.saving = false; this.offers.dirty = false; this.funnels.reset(); this.hidePanels(); this.finish(); }
}
