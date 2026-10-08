const fields = { description: 'seo-description-field', author: 'seo-author', robots: 'seo-robots',
    ogSiteName: 'seo-site-name', twitterCard: 'seo-twitter-card', twitterSite: 'seo-twitter-site' };
const tags = { description: ['name', 'description'], author: ['name', 'author'], robots: ['name', 'robots'],
    ogSiteName: ['property', 'og:site_name'], twitterCard: ['name', 'twitter:card'], twitterSite: ['name', 'twitter:site'] };

/** A text-only preview: user content never enters innerHTML. */
export function headPreview(values) {
    const escape = value => value.replace(/[&<>"']/g, character => ({ '&': '&amp;', '<': '&lt;',
        '>': '&gt;', '"': '&quot;', "'": '&#039;' })[character]);
    return Object.entries(tags).filter(([key]) => values[key]?.trim()).map(([key, [attribute, name]]) =>
        `<meta ${attribute}="${name}" content="${escape(values[key].trim().replace(/[\r\n\t]+/g, ' '))}">`).join('\n');
}

/** Independent AJAX editor; closing retains drafts until the dashboard is left. */
export class SeoSettings {
    constructor(root, api) {
        this.root = root;
        this.api = api;
        this.admin = false;
        this.busy = false;
        this.loaded = false;
        this.saving = false;
        this.retry = () => this.load();
        this.get('seo-open').addEventListener('click', () => this.open());
        this.get('seo-close').addEventListener('click', () => this.close());
        this.get('seo-dialog').addEventListener('cancel', event => { event.preventDefault(); this.close(); });
        this.get('seo-dialog').addEventListener('close', () => this.get('seo-open').focus());
        this.get('seo-form').addEventListener('submit', event => { event.preventDefault(); this.save(); });
        this.get('seo-form').addEventListener('input', () => this.preview());
        this.get('seo-retry').addEventListener('click', () => this.retry());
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
        return Object.fromEntries(Object.entries(fields).map(([key, id]) => [key, this.get(id).value]));
    }

    render(values = {}) {
        Object.entries(fields).forEach(([key, id]) => { this.get(id).value = values[key] ?? ''; });
        this.get('seo-form').hidden = false;
        this.preview();
    }

    preview() {
        const preview = headPreview(this.values());
        this.get('seo-empty').hidden = Boolean(preview);
        this.get('seo-tags').textContent = preview || 'Keine zusätzlichen Meta-Tags.';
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
            this.render((await this.api.request('/api/v1/general')).seo);
            this.loaded = true;
        }, () => this.load());
    }

    async save() {
        if (!this.admin || this.busy || !this.get('seo-form').reportValidity()) return;
        await this.run(async () => {
            const data = await this.api.request('/api/v1/admin/general/seo', this.values());
            this.render(data.seo);
            this.get('seo-success').hidden = false;
        }, () => this.save(), true);
    }
}
