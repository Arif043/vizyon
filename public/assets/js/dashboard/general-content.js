import { ElementForm } from './element-form.js';
import { dialogs } from './action-dialog.js';
import { snackbar } from './snackbar.js';
import { PreviewAction } from './preview.js';

/** Uses the same typed controls and multipart staging as page sections. */
export class GeneralContent {
    constructor(root, api, restoreLocale = () => {}) {
        this.root = root; this.api = api; this.restoreLocale = restoreLocale; this.generation = 0;
        this.get = name => root.querySelector(`#general-content-${name}`);
        this.elements = new ElementForm(root, () => { this.dirty = true; this.get('success').hidden = true; }, 'general-content-element');
        this.elements.basePath = api.basePath;
        this.elements.live = true;
        this.preview = new PreviewAction(this.get('preview'), this.get('preview-status'), { api, payload: () => this.elements.payload(this.data),
            target: () => ({ kind: 'general', locale: this.data.locale }) }, this.get('element-save'));
        this.get('form').addEventListener('submit', event => { event.preventDefault(); this.save(); });
        this.get('retry').addEventListener('click', () => this.retry?.());
        this.get('reload').addEventListener('click', async () => { if (await this.allowLeave()) this.load(true); });
    }
    path() { return '/api/v1/admin/general/content' + (this.api.contentLocale ? '?locale=' + encodeURIComponent(this.api.contentLocale) : ''); }
    async allowLeave() {
        if (this.saving) return false;
        if (this.dirty && !await dialogs.confirm('Ungespeicherte allgemeine Inhalte verwerfen?')) return false;
        if (this.saving) return false;
        this.dirty = false; return true;
    }
    reset() {
        ++this.generation; this.data = null; this.dirty = false; this.elements.clear();
        for (const name of ['form', 'error', 'success', 'loading', 'empty']) this.get(name).hidden = true;
        this.root.setAttribute('aria-busy', 'false');
    }
    async load(force = false) {
        const locale = this.api.contentLocale || '';
        if (this.saving) { if (this.data?.locale && this.api.contentLocale !== this.data.locale) this.restoreLocale(this.data.locale); return; }
        if (this.dirty && this.data?.locale === locale && !force) return;
        if (this.dirty && !await this.allowLeave()) { if (this.data?.locale) this.restoreLocale(this.data.locale); return; }
        const generation = ++this.generation; this.begin(false); this.retry = () => this.load(true);
        try {
            const data = await this.api.request(this.path());
            if (generation !== this.generation) return;
            this.data = data; this.dirty = false; this.render();
        } catch (error) { if (generation === this.generation) this.error(error); }
        finally { if (generation === this.generation) this.finish(); }
    }
    render() {
        const data = this.data; const empty = Object.keys(data.definitions).length === 0;
        this.get('empty').hidden = !empty; this.get('form').hidden = empty;
        this.get('context').textContent = data.locale ? `Inhaltssprache: ${data.locale} · Speichern übernimmt die Werte auf die Website.` : 'Bitte zuerst unter „Sprache und Darstellung“ eine Website-Sprache festlegen.';
        this.elements.render(data.definitions, data.canEdit, data.elements, data.media);
    }
    async save() {
        if (this.saving || !this.data?.canEdit) return;
        const fields = this.elements.validate();
        if (Object.keys(fields).length) { this.error(Object.assign(new Error('Bitte die markierten Felder korrigieren.'), { fields })); return; }
        let payload; try { payload = this.elements.payload(this.data); } catch (error) { this.error(error); return; }
        const generation = this.generation; this.saving = true; this.begin(true); this.retry = () => this.save();
        try {
            const data = await this.api.request(this.path(), payload, {}, 300000);
            if (generation !== this.generation) return;
            this.data = data; this.dirty = false; this.render();
            this.get('success').textContent = 'Allgemeine Inhalte gespeichert.'; this.get('success').hidden = false;
            snackbar.show('Allgemeine Inhalte gespeichert.', this.get('success'));
        } catch (error) {
            if (error.code === 'invalid_csrf_token') await this.api.session().catch(() => {});
            if (generation === this.generation) this.error(error);
        } finally { this.saving = false; if (generation === this.generation) this.finish(); }
    }
    begin(saving) {
        this.get('loading').textContent = saving ? 'Inhalte werden gespeichert …' : 'Allgemeine Inhalte werden geladen …';
        this.get('loading').hidden = false; this.root.setAttribute('aria-busy', 'true');
        this.get('error').hidden = this.get('success').hidden = true; this.elements.errors(); this.elements.access(true);
        if (!saving) this.get('form').hidden = this.get('empty').hidden = true;
    }
    finish() { this.get('loading').hidden = true; this.root.setAttribute('aria-busy', 'false'); this.elements.access(false); }
    error(error) {
        this.elements.errors(error.fields); this.get('error-message').textContent = error.message;
        this.get('error').hidden = false; this.get('reload').hidden = error.status !== 409;
        this.get('retry').hidden = error.status === 409 || error.status === 403 || error.status === 422 || !!error.fields;
        this.get('error').focus();
    }
}
