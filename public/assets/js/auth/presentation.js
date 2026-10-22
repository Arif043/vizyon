const fields = ['language', 'timezone', 'dateFormat', 'timeFormat'];

/** Owns the second installation slide without retaining registration credentials. */
export class InstallationPresentation {
    constructor(root, api, complete) {
        this.root = root; this.api = api; this.complete = complete;
        this.active = false; this.busy = false; this.generation = 0;
        this.get = name => root.querySelector(`#setup-${name}`);
        this.get('form').addEventListener('submit', event => { event.preventDefault(); this.save(); });
        this.get('form').addEventListener('change', event => this.clearField(event.target.name));
        this.get('retry').addEventListener('click', () => this.retry?.());
        this.get('reload').addEventListener('click', () => this.load());
    }

    async open() {
        this.active = true;
        this.root.dataset.setupStep = 'presentation';
        this.root.querySelector('#auth-form').hidden = true;
        this.root.querySelector('.access-nav').hidden = true;
        this.root.querySelector('#setup-progress').hidden = false;
        this.root.querySelector('#setup-step-account').removeAttribute('aria-current');
        this.root.querySelector('#setup-step-presentation').setAttribute('aria-current', 'step');
        this.root.querySelector('#page-title').textContent = 'Deine Website einrichten.';
        this.root.querySelector('#page-intro').textContent = 'Dein Zugang ist bereit. Lege jetzt Sprache und Zeitdarstellung fest.';
        this.get('presentation').hidden = false;
        this.root.querySelector('#page-title').focus();
        await this.load();
    }

    async run(message, operation, retry) {
        if (this.busy || !this.active) return;
        const generation = this.generation;
        this.retry = retry; this.setBusy(true, message);
        this.get('error').hidden = true;
        this.get('success').hidden = true; this.get('empty').hidden = true;
        try { await operation(() => this.active && generation === this.generation); }
        catch (error) { if (this.active && generation === this.generation) await this.error(error); }
        finally {
            if (this.active && generation === this.generation) this.setBusy(false);
        }
    }

    setBusy(busy, message = '') {
        this.busy = busy;
        if (message) this.get('loading').textContent = message;
        this.get('loading').hidden = !busy;
        this.get('fields').disabled = busy;
        this.get('presentation').setAttribute('aria-busy', String(busy));
    }

    async load() {
        await this.run('Einstellungen werden geladen …', async current => {
            const [choices, settings] = await Promise.all([
                this.api.request('/api/v1/general/presentation-options'), this.api.request('/api/v1/general'),
            ]);
            if (!current()) return;
            if (fields.some(field => !choices[field] || Object.keys(choices[field]).length === 0)) {
                this.get('empty').hidden = false; this.get('form').hidden = true; return;
            }
            for (const field of fields) this.fill(field, choices[field], settings.presentation?.[field]);
            this.get('form').hidden = false;
        }, () => this.load());
    }

    fill(field, choices, saved) {
        const select = this.get(field);
        const selected = select.value || saved || '';
        const placeholder = document.createElement('option');
        placeholder.value = ''; placeholder.textContent = 'Bitte auswählen'; placeholder.disabled = true;
        select.replaceChildren(placeholder);
        for (const [value, label] of Object.entries(choices)) {
            const option = document.createElement('option'); option.value = value; option.textContent = label;
            select.append(option);
        }
        select.value = selected; this.clearField(field);
    }

    async save() {
        if (!this.active || this.busy || this.finished || !this.get('form').reportValidity()) return;
        const payload = Object.fromEntries(fields.map(field => [field, this.get(field).value]));
        payload.languages = [payload.language];
        fields.forEach(field => this.clearField(field));
        await this.run('Einrichtung wird abgeschlossen …', async current => {
            await this.api.request('/api/v1/admin/general/initialize', payload);
            if (!current()) return;
            this.finished = true; this.get('form').hidden = true;
            this.get('success').hidden = false;
            this.complete();
        }, () => this.save());
    }

    clearField(field) {
        if (!fields.includes(field)) return;
        this.get(field).removeAttribute('aria-invalid');
        this.get(`${field}-error`).hidden = true;
    }

    async error(error) {
        if (error.code === 'invalid_csrf_token') await this.api.session().catch(() => {});
        if (!this.active) return;
        for (const field of fields) {
            if (!error.fields?.[field]) continue;
            this.get(field).setAttribute('aria-invalid', 'true');
            this.get(`${field}-error`).textContent = error.fields[field];
            this.get(`${field}-error`).hidden = false;
        }
        this.get('error-message').textContent = error.status === 401
            ? 'Deine Sitzung ist abgelaufen. Bitte melde dich erneut an; dein Zugang ist bereits angelegt.' : error.message;
        if (error.status === 401) this.retry = () => window.location.replace(`${this.api.basePath}/admin/login`);
        this.get('error').hidden = false; this.get('error').focus();
    }

    dispose() { this.active = false; ++this.generation; }
}
