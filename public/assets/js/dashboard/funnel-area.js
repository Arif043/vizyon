import { showLoading, hideLoading } from './loading-notice.js';
import { dialogs } from './action-dialog.js';
import { snackbar } from './snackbar.js';
import { FunnelForm } from './funnel-form.js';
import { FunnelCreate } from './funnel-create.js';
import { ContactList } from './funnel-contacts.js';
import { FunnelDetail } from './funnels.js';
import { funnelRoute } from './funnel-routes.js';
import { renderViews } from './funnel-views.js';

export { funnelRoute };

/** The section "Funnels": list, one funnel, forms and contacts; loading, error with retry, empty and success states. */
export class FunnelArea {
    constructor(root, api) {
        this.root = root; this.api = api; this.generation = 0; this.saving = false; this.data = null; this.hash = '#funnels';
        this.days = 30; this.cache = null;
        this.get = key => root.querySelector(`#funnel-${key}`);
        this.editor = new FunnelForm(this); this.creator = new FunnelCreate(this); this.contacts = new ContactList(this); this.funnels = new FunnelDetail(this.get('detail'), this);
        this.get('retry').addEventListener('click', () => this.retry?.());
        this.get('reload').addEventListener('click', async () => { if (await this.allowLeave()) this.load(this.hash); });
        root.addEventListener('click', event => this.navigate(event));
    }
    get dirty() { return this.editor.dirty || this.funnels.unsaved; }
    get busy() { return this.saving || this.funnels.saving; }
    discard() { this.editor.dirty = false; this.funnels.discard(); }
    async allowLeave() {
        if (this.busy || (this.dirty && !await dialogs.confirm('Ungespeicherte Änderungen verwerfen?')) || this.busy) return false;
        this.discard(); return true;
    }
    async navigate(event) {
        const link = event.target.closest?.('a[data-funnel-link]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault(); await this.open(link.getAttribute('href'));
    }
    /** Goes to another route of the area, as a click on one of its links does. */
    async open(hash) {
        if (!await this.allowLeave()) return;
        history.pushState(null, '', hash);
        return this.data ? this.show(location.hash, true) : this.load(location.hash);
    }
    /** Loads the funnels anew and shows the route of `hash`. */
    async load(hash = location.hash) {
        if (this.saving || (this.dirty && !await this.allowLeave())) { history.replaceState(null, '', this.hash); return; }
        const generation = ++this.generation; this.retry = () => this.load(this.hash);
        this.hash = hash.startsWith('#funnels') ? hash : '#funnels'; this.cache = null; this.begin('Funnels werden geladen …');
        try {
            const data = await this.api.request('/api/v1/admin/funnels/settings');
            if (generation !== this.generation) return;
            this.data = data; this.finish(); this.warn(data.mail); await this.show(this.hash);
        } catch (error) {
            if (generation === this.generation) { this.finish(); this.hidePanels(); this.error(error); }
        }
    }
    /** Shows a route of loaded data; asks before unsaved changes of another route are dropped. */
    async show(hash, focus = false) {
        if (this.asking || (hash === this.hash && this.dirty)) return;
        if (hash !== this.hash && this.dirty) {
            this.asking = true; const leave = await dialogs.confirm('Ungespeicherte Änderungen verwerfen?'); this.asking = false;
            if (!leave) { history.replaceState(null, '', this.hash); return; }
            this.discard();
        }
        this.hash = hash; return renderViews(this, funnelRoute(hash), focus);
    }
    /** The funnels of the chosen period, fetched once until something changes. */
    async funnelData(days) {
        if (this.cache?.days === days) return this.cache;
        const generation = this.generation; this.begin('Funnels werden geladen …', true);
        try {
            const data = await this.api.request(`/api/v1/admin/funnels?days=${days}`);
            const funnels = data.funnels.map(funnel => ({ ...funnel, newsletter: data.newsletter, emails: data.emails, targets: data.targets }));
            if (generation !== this.generation) return null;
            this.finish(); return this.cache = { days, funnels, templates: data.templates };
        } catch (error) {
            if (generation === this.generation) { this.finish(); this.retry = () => this.show(this.hash); this.error(error); }
            return null;
        }
    }
    /** Another period for the open funnel; a draft keeps its values. */
    period(days) { this.days = days; return renderViews(this, funnelRoute(this.hash)); }
    /** Loads both views of the funnels anew after a save and draws the route again. */
    async refresh() {
        const data = await this.api.request('/api/v1/admin/funnels/settings');
        this.data = data; this.cache = null;
        await renderViews(this, funnelRoute(this.hash));
    }
    /** Keeps the cached list in step with saved costs. */
    spent(id, economics) {
        if (this.cache) this.cache.funnels = this.cache.funnels.map(other => (other.id === id ? { ...other, economics } : other));
    }
    warn(mail) {
        const warnings = [...(mail.configured ? [] : ['E-Mails gehen nicht hinaus: SMTP ist nicht eingerichtet (MAIL_SMTP_HOST in der .env).']),
            ...(mail.origin ? [] : ['Links in E-Mails fehlen: WEBSITE_ORIGIN ist nicht gesetzt.'])];
        if (warnings.length) warnings.push('Bis dahin können Besucher nur frei herunterladbare Dateien bekommen.');
        this.get('mail-warning').textContent = warnings.join(' '); this.get('mail-warning').hidden = warnings.length === 0;
    }
    hidePanels() { for (const name of ['list', 'new', 'editor', 'contacts-view', 'detail']) this.get(name).hidden = true; }
    /** Sends one write to the funnels; the answer is the complete fresh list. Options: retry, fields, next. */
    async write(path, payload, message, options = {}) {
        if (this.saving) return;
        const generation = this.generation; this.saving = true; this.retry = options.retry; this.begin('Wird gespeichert …', true);
        try {
            const data = await this.api.request(`/api/v1/admin/funnels/settings${path}`, payload, {}, 120000);
            if (generation !== this.generation) return;
            this.editor.dirty = false; this.funnels.discard(); options.fields?.({}); this.data = data; this.cache = null;
            const next = options.next?.(data) ?? this.hash; history.replaceState(null, '', next);
            this.finish(); await this.show(next);
            this.get('success').textContent = message; this.get('success').hidden = false; snackbar.show(message, this.get('success'));
        } catch (error) {
            if (error.code === 'invalid_csrf_token') await this.api.session().catch(() => {});
            if (generation === this.generation) { this.finish(); options.fields?.(error.fields || {}); this.error(error); }
        } finally { this.saving = false; }
    }
    begin(text, saving = false) {
        this.get('loading').textContent = text; showLoading(this.get('loading'), this.saving);
        this.get('error').hidden = this.get('success').hidden = true; this.root.setAttribute('aria-busy', 'true');
        this.editor.busy(true); if (!saving) this.hidePanels();
    }
    finish() { hideLoading(this.get('loading')); this.root.setAttribute('aria-busy', 'false'); this.editor.busy(false); }
    error(error) {
        this.get('error-message').textContent = error.message; this.get('error').hidden = false;
        this.get('retry').hidden = [403, 404, 409, 422].includes(error.status); this.get('reload').hidden = error.status !== 409; this.get('error').focus();
    }
    suspend() { ++this.generation; }
    reset() { ++this.generation; this.data = this.cache = null; this.saving = false; this.editor.dirty = false; this.funnels.reset(); this.hidePanels(); this.finish(); }
}
