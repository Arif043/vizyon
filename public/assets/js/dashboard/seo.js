import { headPreview, previewNotes } from './seo-preview.js';
export { headPreview } from './seo-preview.js';

const fields = { description: 'seo-description-field', author: 'seo-author', robots: 'seo-robots',
    ogSiteName: 'seo-site-name', twitterCard: 'seo-twitter-card', twitterSite: 'seo-twitter-site',
    titleTemplate: 'seo-title-template', websiteName: 'seo-website-name', websiteAlternateName: 'seo-website-alternate-name',
    publisherName: 'seo-publisher-name', previewAlt: 'seo-preview-alt', googleVerification: 'seo-google-verification' };
const localized = ['description', 'titleTemplate', 'ogSiteName', 'websiteName', 'websiteAlternateName', 'previewAlt'];
/** Independent AJAX editor; closing retains drafts until the dashboard is left. */
export class SeoSettings {
    constructor(root, api) {
        this.root = root;
        this.api = api;
        this.admin = false;
        this.busy = false;
        this.loaded = false;
        this.common = {};
        this.translations = {};
        this.locale = '';
        this.context = {};
        this.saving = false;
        this.retry = () => this.load();
        this.get('seo-open').addEventListener('click', () => this.open());
        this.get('seo-close').addEventListener('click', () => this.close());
        this.get('seo-dialog').addEventListener('cancel', event => { event.preventDefault(); this.close(); });
        this.get('seo-dialog').addEventListener('close', () => this.get('seo-open').focus());
        this.get('seo-form').addEventListener('submit', event => { event.preventDefault(); this.save(); });
        this.get('seo-form').addEventListener('input', () => this.preview());
        this.get('seo-retry').addEventListener('click', () => this.retry());
        this.get('seo-locale').addEventListener('change', () => {
            this.values();
            this.locale = this.get('seo-locale').value;
            this.renderFields();
        });
        for (const slot of ['preview', 'logo']) {
            this.get(`seo-${slot}`).addEventListener('change', () => { this.get(`seo-remove-${slot}`).checked = false; this.preview(); });
            this.get(`seo-remove-${slot}`).addEventListener('change', () => { this.get(`seo-${slot}`).value = ''; this.preview(); });
        }
    }

    get(id) { return this.root.querySelector(`#${id}`); }

    setAccess(admin) {
        this.admin = admin;
        this.get('seo-fields').disabled = this.busy || !admin;
        this.get('seo-save').hidden = !admin;
        this.get('seo-save').disabled = this.busy;
        this.get('seo-readonly').hidden = admin;
        this.get('seo-close').disabled = this.saving;
    }

    async open() {
        this.get('seo-dialog').showModal();
        this.get('seo-close').focus();
        if (!this.loaded) await this.load();
    }

    close() {
        if (!this.saving) this.get('seo-dialog').close();
    }

    values() {
        for (const [key, id] of Object.entries(fields)) {
            if (this.locale && localized.includes(key)) {
                (this.translations[this.locale] ??= {})[key] = this.get(id).value;
            } else this.common[key] = this.get(id).value;
        }
        return { ...this.common, translations: this.translations };
    }

    render(values = {}) {
        this.common = Object.fromEntries(Object.keys(fields).map(key => [key, values[key] ?? '']));
        this.translations = structuredClone(Object.fromEntries(Object.entries(values.translations || {})));
        this.renderFields();
        this.get('seo-form').hidden = false;
    }

    renderFields() {
        Object.entries(fields).forEach(([key, id]) => {
            this.get(id).value = this.locale && localized.includes(key) ? this.translations[this.locale]?.[key] ?? '' : this.common[key] ?? '';
        });
        this.preview();
    }

    configure(data) {
        this.context = { ...data, origin: this.root.dataset?.websiteOrigin || '' };
        const select = this.get('seo-locale');
        const languages = [...new Set([...(data.presentation?.languages || []), ...Object.keys(data.seo?.translations || {})])];
        select.replaceChildren(...['', ...languages].map(locale => {
            const option = document.createElement('option');
            option.value = locale;
            option.textContent = locale || 'Allgemeine Vorgabe';
            return option;
        }));
        select.value = this.locale;
        for (const slot of ['preview', 'logo']) {
            const url = data.seoMedia?.[slot]?.url;
            this.get(`seo-${slot}-current`).hidden = !url;
            this.get(`seo-${slot}-current`).href = url || '';
            this.get(`seo-${slot}-empty`).hidden = Boolean(url);
        }
    }

    preview() {
        const values = this.values();
        const translated = Object.fromEntries(Object.entries(this.translations[this.locale] || {}).filter(([, value]) => value.trim()));
        const effective = { ...values, ...translated };
        const context = this.previewContext();
        const preview = headPreview(effective, context);
        this.get('seo-empty').hidden = Object.entries(values).some(([key, value]) => key !== 'translations' && Boolean(value?.trim()));
        this.get('seo-tags').textContent = preview || 'Keine zusätzlichen Head-Tags.';
        this.get('seo-preview-notes').textContent = previewNotes(effective, context);
    }

    previewContext() {
        const context = { ...this.context, locale: this.locale || this.context.presentation?.language, seoMedia: { ...this.context.seoMedia } };
        for (const slot of ['preview', 'logo']) {
            if (this.get(`seo-${slot}`).files?.[0] || this.get(`seo-remove-${slot}`).checked) {
                context.seoMedia[slot] = null;
                context.pendingMedia = true;
            }
        }
        return context;
    }

    async run(operation, retry, saving = false) {
        if (this.busy) return;
        this.busy = true;
        this.saving = saving;
        this.retry = retry;
        this.get('seo-dialog').setAttribute('aria-busy', 'true');
        this.get('seo-loading').textContent = saving ? 'SEO-Einstellungen werden gespeichert …' : 'SEO-Einstellungen werden geladen …';
        this.get('seo-loading').hidden = false;
        this.get('seo-error').hidden = true;
        this.get('seo-success').hidden = true;
        this.setAccess(this.admin);
        try { await operation(); }
        catch (error) { await this.error(error); }
        finally {
            this.busy = false;
            this.saving = false;
            this.get('seo-loading').hidden = true;
            this.get('seo-dialog').setAttribute('aria-busy', 'false');
            this.setAccess(this.admin);
        }
    }

    async error(error) {
        if (error.code === 'invalid_csrf_token') await this.api.session().catch(() => {});
        if (error.status === 401 || error.status === 403 && error.code !== 'invalid_csrf_token') this.admin = false;
        this.get('seo-error-message').textContent = error.message;
        this.get('seo-error').hidden = false;
        if (this.get('seo-dialog').open) this.get('seo-error').focus();
    }

    async load() {
        await this.run(async () => {
            const data = await this.api.request('/api/v1/general');
            this.configure(data);
            this.render(data.seo);
            this.loaded = true;
        }, () => this.load());
    }

    async save() {
        if (!this.admin || this.busy || !this.get('seo-form').reportValidity()) return;
        await this.run(async () => {
            const data = await this.api.request('/api/v1/admin/general/seo', this.payload(), {}, 120000);
            this.configure(data);
            this.render(data.seo);
            for (const slot of ['preview', 'logo']) {
                this.get(`seo-${slot}`).value = '';
                this.get(`seo-remove-${slot}`).checked = false;
            }
            this.preview();
            this.get('seo-success').hidden = false;
        }, () => this.save(), true);
    }

    payload() {
        const values = this.values();
        const changed = ['preview', 'logo'].some(slot => this.get(`seo-${slot}`).files?.[0] || this.get(`seo-remove-${slot}`).checked);
        if (!changed) return values;
        const body = new FormData();
        body.set('seo', JSON.stringify(values));
        for (const slot of ['preview', 'logo']) {
            const file = this.get(`seo-${slot}`).files?.[0];
            if (file) body.set(slot, file);
            body.set(slot === 'preview' ? 'removePreview' : 'removeLogo', this.get(`seo-remove-${slot}`).checked ? '1' : '0');
        }
        return body;
    }
}
