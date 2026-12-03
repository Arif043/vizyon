import { ImageUpload } from '../images/upload.js';
import { snackbar } from './snackbar.js';
import { present } from './settings-pager.js';
import { attachTagInfo } from './tag-info.js';

/** Owns AJAX website defaults; optional editing stays separate from automatic optimization. */
export class GeneralSettings {
    constructor(root, api) {
        this.root = root;
        this.api = api;
        this.busy = false;
        this.saving = false;
        this.admin = false;
        this.loaded = false;
        this.retry = () => this.load(true);
        this.get('general-open').addEventListener('click', () => this.open());
        this.get('general-close').addEventListener('click', () => this.close());
        this.get('general-dialog').addEventListener('cancel', event => { event.preventDefault(); this.close(); });
        this.get('general-dialog').addEventListener('close', () => {
            if (this.get('general-open').isConnected !== false) this.get('general-open').focus();
        });
        this.get('general-form').addEventListener('submit', event => { event.preventDefault(); this.save(); });
        this.get('general-retry').addEventListener('click', () => this.retry());
        this.get('website-favicon').addEventListener('change', () => { this.get('remove-favicon').checked = false; this.faviconError(''); });
        this.get('remove-favicon').addEventListener('change', () => { this.get('website-favicon').value = ''; this.faviconError(''); });
        this.get('favicon-image').addEventListener('load', () => this.previewState('ready'));
        this.get('favicon-image').addEventListener('error', () => this.previewState('error'));
        this.get('favicon-preview-retry').addEventListener('click', () => {
            this.previewState('loading');
            this.get('favicon-image').src = `${this.faviconUrl}?preview=${Date.now()}`;
        });
        this.imageUpload = new ImageUpload(this.get('website-favicon'), this.get('favicon-edit'), this.get('favicon-selected'),
            () => this.get('remove-favicon').checked ? null : this.faviconEditUrl, () => this.admin && !this.busy,
            { noun: 'Favicon', label: this.get('favicon-picker-label'), empty: this.get('general-empty'), remove: { button: this.get('favicon-remove'), checkbox: this.get('remove-favicon'), stored: () => this.faviconEditUrl } });
        this.get('remove-favicon').addEventListener('change', () => this.imageUpload.refresh());
        attachTagInfo(this.get('default-title'), 'defaultTitle');
        attachTagInfo(this.get('website-favicon'), 'favicon', () => this.faviconValue());
    }
    /** Favicon head value: a new file's name until saving creates its URL, else the saved URL. */
    faviconValue() {
        const file = this.get('website-favicon').files?.[0];
        if (file) return `${file.name} (URL entsteht beim Speichern)`;
        return this.get('remove-favicon').checked ? '' : this.faviconUrl || '';
    }

    get(id) { return this.root.querySelector(`#${id}`); }

    async open() {
        if (!this.get('general-dialog').open) present(this.get('general-dialog'));
        this.get('general-dialog-title').focus();
        await this.load();
    }

    close(force = false) {
        if (force || !this.saving) this.get('general-dialog').close();
    }

    setAccess(admin) {
        this.admin = admin;
        this.get('general-readonly').hidden = admin;
        this.get('general-save').hidden = !admin;
        this.get('general-save').disabled = this.busy || !admin || !this.loaded;
        this.get('general-fields').disabled = this.busy || !admin;
        this.get('general-close').disabled = this.saving;
        this.imageUpload?.refresh();
    }

    async run(operation, retry, saving = false) {
        if (this.busy) return;
        this.busy = true;
        this.saving = saving;
        this.retry = retry;
        this.get('general-error').hidden = true;
        this.get('general-success').hidden = true;
        this.get('general-loading').hidden = false;
        this.get('general-dialog').setAttribute('aria-busy', 'true');
        this.setAccess(this.admin);
        try { await operation(); }
        catch (error) { await this.error(error); }
        finally {
            this.busy = false;
            this.saving = false;
            this.get('general-dialog').setAttribute('aria-busy', 'false');
            this.get('general-loading').hidden = true;
            this.setAccess(this.admin);
        }
    }

    async error(error) {
        if (error.code === 'invalid_csrf_token') await this.api.session().catch(() => {});
        if (error.status === 401 || error.status === 403 && error.code !== 'invalid_csrf_token') this.admin = false;
        this.get('general-error-message').textContent = error.message;
        this.get('general-error').hidden = false;
        const fileError = error.fields?.favicon || (['invalid_favicon', 'invalid_image', 'invalid_upload', 'unsupported_media', 'upload_too_large'].includes(error.code) ? error.message : '');
        this.faviconError(fileError);
        (fileError ? this.get('website-favicon') : this.get('general-retry')).focus();
    }

    faviconError(message) {
        this.get('favicon-error').textContent = message;
        this.get('favicon-error').hidden = !message;
        if (message) this.get('website-favicon').setAttribute('aria-invalid', 'true');
        else this.get('website-favicon').removeAttribute('aria-invalid');
    }

    async load(force = false) {
        if (this.loaded && !force || this.busy) return;
        this.get('general-loading').textContent = 'Einstellungen werden geladen …';
        await this.run(async () => {
            this.render(await this.api.request('/api/v1/general'));
            this.loaded = true;
        }, () => this.load(true));
    }

    render(data) {
        this.faviconError('');
        this.get('default-title').value = data.defaultTitle;
        const favicon = data.favicon?.faviconUrl;
        this.faviconUrl = favicon || null;
        this.faviconEditUrl = data.favicon?.url || favicon || null;
        this.get('general-empty').hidden = Boolean(favicon);
        this.get('favicon-preview').hidden = !favicon;
        if (favicon) {
            this.faviconUrl = favicon;
            this.previewState('loading');
            this.get('favicon-image').src = favicon;
        }
        else this.get('favicon-image').removeAttribute('src');
        this.get('general-form').hidden = false;
        this.imageUpload.refresh();
    }

    previewState(state) {
        this.get('favicon-image').hidden = state !== 'ready';
        this.get('favicon-preview-loading').hidden = state !== 'loading';
        this.get('favicon-preview-error').hidden = state !== 'error';
        this.get('favicon-preview-retry').hidden = state !== 'error';
    }

    async save() {
        if (!this.admin || this.busy || !this.get('general-form').reportValidity()) return;
        const payload = new FormData();
        payload.set('defaultTitle', this.get('default-title').value);
        payload.set('removeFavicon', this.get('remove-favicon').checked ? '1' : '0');
        const file = this.get('website-favicon').files[0];
        if (file) payload.set('favicon', file);
        this.get('general-loading').textContent = 'Einstellungen werden gespeichert …';
        await this.run(async () => {
            const data = await this.api.request('/api/v1/admin/general', payload, {}, 120000);
            this.render(data);
            this.get('website-favicon').value = '';
            this.get('remove-favicon').checked = false;
            this.imageUpload.refresh();
            this.get('general-success').hidden = false;
            snackbar.show('Website-Einstellungen gespeichert.', this.get('general-success'));
        }, () => this.save(), true);
    }
}
