import { ElementForm } from './element-form.js';
import { elementNode } from './element-core.js';
import { CampaignForm, campaignStates } from './campaign-form.js';
import { dialogs } from './action-dialog.js';
import { snackbar } from './snackbar.js';
import { PreviewAction } from './preview.js';

/** Versioned AJAX navigation, four states and protected local drafts for popup campaigns. */
export class Campaigns {
    constructor(root, api, restoreLocale = () => {}) {
        this.root = root; this.api = api; this.restoreLocale = restoreLocale; this.generation = 0; this.dirty = false; this.saving = false;
        this.get = key => root.querySelector(`#campaign-${key}`); this.split = root.dataset?.split !== undefined;
        this.elements = new ElementForm(root, () => this.changed(), 'campaign-element'); this.elements.basePath = api.basePath;
        this.form = new CampaignForm(this);
        this.preview = new PreviewAction(this.get('preview'), this.get('preview-status'), { api, payload: () => this.form.payload(),
            target: () => ({ kind: 'popup', locale: this.data.locale, ...(this.campaign?.id ? { id: this.campaign.id } : {}) }) }, this.get('save'));
        this.get('form').addEventListener('input', () => this.changed());
        this.get('form').addEventListener('submit', event => { event.preventDefault(); this.save(); });
        this.get('template').addEventListener('change', () => this.form.content());
        this.get('retry').addEventListener('click', () => this.retry?.());
        this.get('reload').addEventListener('click', async () => { if (await this.allowLeave()) this.load(this.hash, true); });
        for (const action of ['publish', 'unpublish', 'delete']) this.get(action).addEventListener('click', () => this.transition(action));
        root.addEventListener('click', event => this.navigate(event));
    }
    changed() { this.dirty = true; this.get('success').hidden = true; this.form.access(); }
    path(id = '', action = '') { return `/api/v1/admin/popups${id ? '/' + id : ''}${action ? '/' + action : ''}${this.api.contentLocale ? '?locale=' + encodeURIComponent(this.api.contentLocale) : ''}`; }
    async allowLeave() {
        if (this.saving || (this.dirty && !await dialogs.confirm('Ungespeicherte Kampagnenänderungen verwerfen?')) || this.saving) return false;
        this.dirty = false; return true;
    }
    reset() {
        ++this.generation; this.data = this.campaign = null; this.dirty = false; this.elements.clear();
        this.get('list').replaceChildren();
        for (const key of ['overview', 'form', 'error', 'success', 'loading']) this.get(key).hidden = true;
        this.root.setAttribute('aria-busy', 'false');
    }
    suspend() { ++this.generation; this.data = null; this.get('loading').hidden = true; }
    async navigate(event) {
        const link = event.target.closest('a[data-campaign-link]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault(); if (!await this.allowLeave()) return;
        history.pushState(null, '', link.getAttribute('href')); this.load(location.hash);
    }
    async load(hash = location.hash, force = false) {
        const route = /^#popups(?:\/(new|[a-f0-9]{32}))?$/.exec(hash); const id = route?.[1] || '';
        if (this.saving || (this.dirty && !await this.allowLeave())) {
            history.replaceState(null, '', this.hash || '#popups');
            if (this.data?.locale) this.restoreLocale(this.data.locale); return;
        }
        const generation = ++this.generation; this.begin(false); this.hash = route ? hash : '#popups';
        this.retry = () => this.load(this.hash, true);
        try {
            const data = await this.api.request(this.path(id === 'new' ? '' : id));
            if (generation !== this.generation) return;
            this.data = data; this.campaign = data.campaign || null; this.dirty = false;
            if (id && (this.campaign || Object.keys(data.templates).length)) { this.showView('detail'); this.get('form').hidden = false; this.form.render(data, this.campaign); this.get('title').focus(); this.syncList(id, generation); }
            else this.overview();
        } catch (error) { if (generation === this.generation) this.error(error); }
        finally { if (generation === this.generation) this.finish(); }
    }
    showView(view) { if (this.split) this.get('split').dataset.view = view; }
    /** Keeps the campaign list beside the open campaign; the back link covers failures. */
    async syncList(id, generation) {
        if (!this.split) return;
        try {
            const data = await this.api.request(this.path());
            if (generation === this.generation) this.overview(data, id);
        } catch { /* Optional context only. */ }
    }
    overview(data = this.data, active = '') {
        const rows = data.campaigns || []; this.get('overview').hidden = false;
        if (!active) this.showView('overview');
        if (!active) this.get('form').hidden = true; this.get('empty').hidden = rows.length > 0;
        const configured = Object.keys(data.templates).length > 0;
        this.get('unconfigured').hidden = configured; this.get('new').hidden = !configured || !data.canEdit;
        this.get('count').textContent = `${rows.length} ${rows.length === 1 ? 'Kampagne' : 'Kampagnen'} · ${data.locale}`;
        this.get('list').replaceChildren(...rows.map(campaign => {
            const item = elementNode('li'); const link = elementNode('a', campaign.name); link.href = `#popups/${campaign.id}`; link.dataset.campaignLink = '';
            if (campaign.id === active) link.setAttribute('aria-current', 'page');
            const meta = elementNode('span', '', 'campaign-meta'); const state = elementNode('span', campaignStates[campaign.status], 'campaign-state'); state.dataset.status = campaign.status;
            meta.append(state, elementNode('span', `${campaign.templateChanged ? 'Vorlage prüfen · ' : ''}${campaign.pageKeys.length ? campaign.pageKeys.map(key => data.pages[key]?.label || key).join(', ') : 'Alle Seiten'}`));
            link.append(meta);
            item.append(link); return item;
        }));
    }
    async save() {
        if (this.saving || !this.data?.canEdit || !this.get('form').reportValidity()) return;
        const fields = this.elements.validate(); if (Object.keys(fields).length) return this.error(Object.assign(new Error('Bitte die markierten Elemente korrigieren.'), { fields, status: 422 }));
        let payload; try { payload = this.form.payload(); } catch (error) { return this.error(error); }
        await this.write(this.path(this.campaign?.id), payload, 'Kampagne gespeichert. Die Änderungen gelten im eingestellten Zeitraum.', () => this.save());
    }
    async transition(action) {
        if (this.saving || !this.data?.canEdit || !this.campaign) return;
        if (this.dirty) return this.error(Object.assign(new Error('Bitte Änderungen zuerst speichern oder verwerfen.'), { status: 422 }));
        const labels = { publish: 'Diese Kampagne wieder für ihren Zeitraum aktivieren?', unpublish: 'Diese Kampagne sofort deaktivieren?', delete: 'Diese Kampagne endgültig löschen?' };
        const generation = this.generation;
        if (!await dialogs.confirm(labels[action]) || this.saving || generation !== this.generation) return;
        await this.write(this.path(this.campaign.id, action), { version: this.campaign.version, schemaHash: this.data.schemaHash }, action === 'publish' ? 'Kampagne für den gespeicherten Zeitraum freigegeben.' : action === 'delete' ? 'Kampagne gelöscht.' : 'Kampagne zurückgezogen.', () => this.transition(action));
    }
    async write(path, payload, message, retry) {
        const generation = this.generation; this.saving = true; this.begin(true); this.retry = retry;
        try {
            const data = await this.api.request(path, payload, {}, 300000);
            if (generation !== this.generation) return;
            this.data = data; this.campaign = data.campaign || null; this.dirty = false;
            this.hash = this.campaign ? `#popups/${this.campaign.id}` : '#popups'; history.replaceState(null, '', this.hash);
            if (this.campaign) { this.form.render(data, this.campaign); this.syncList(this.campaign.id, generation); } else this.overview();
            this.get('success').textContent = message; this.get('success').hidden = false;
            snackbar.show(message, this.get('success'));
        } catch (error) {
            if (error.code === 'invalid_csrf_token') await this.api.session().catch(() => {});
            if (generation === this.generation) this.error(error);
        } finally { this.saving = false; if (generation === this.generation) this.finish(); }
    }
    begin(saving) {
        this.get('loading').textContent = saving ? 'Kampagne wird gespeichert …' : 'Kampagnen werden geladen …';
        this.get('loading').hidden = false; this.get('error').hidden = this.get('success').hidden = true;
        if (!saving) { this.get('form').hidden = true; if (!this.split) this.get('overview').hidden = true; }
        this.root.setAttribute('aria-busy', 'true'); this.form.errors(); this.elements.access(true); this.form.access();
        this.get('settings').disabled = this.get('delivery').disabled = true;
        for (const action of ['save', 'publish', 'unpublish', 'delete']) this.get(action).disabled = true;
    }
    finish() { this.get('loading').hidden = true; this.root.setAttribute('aria-busy', 'false'); this.form.access(); }
    error(error) {
        this.get('error-message').textContent = error.message; this.form.errors(error.fields);
        this.get('error').hidden = false; this.get('retry').hidden = [403, 409, 422].includes(error.status);
        this.get('reload').hidden = error.status !== 409; this.get('error').focus();
    }
}
