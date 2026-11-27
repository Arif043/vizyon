import { snackbar } from './snackbar.js';
import { groupHint } from './group-hint.js';

/** Creates team accounts in the dashboard without changing the current route. */
export class UserCreation {
    constructor(root, api, onChange) {
        this.root = root;
        this.api = api;
        this.onChange = onChange;
        this.admin = false;
        this.busy = false;
        this.generation = 0;
        root.querySelector('#add-user').addEventListener('click', () => this.open());
        this.get('close').addEventListener('click', () => this.close());
        this.get('dialog').addEventListener('cancel', event => { event.preventDefault(); this.close(); });
        this.get('dialog').addEventListener('close', () => { this.passwordVisible(false); root.querySelector('#add-user').focus(); });
        this.get('form').addEventListener('submit', event => { event.preventDefault(); this.save(); });
        this.get('form').addEventListener('input', () => this.clearErrors());
        this.get('retry').addEventListener('click', () => this.save());
        this.get('password-toggle').addEventListener('click', () => {
            if (!this.busy) this.passwordVisible(this.get('password').type === 'password');
        });
        this.passwordVisible(false);
        this.updateGroupHint = groupHint(this.get('group'), this.get('group-hint'));
    }

    get(key) { return this.root.querySelector(`#create-user-${key}`); }
    fields() { return this.root.querySelectorAll('#create-user-form input, #create-user-form select'); }
    setAccess(admin) { this.admin = admin; if (!admin) this.reset(); }
    open() { if (this.admin && !this.busy) { this.controls(false); this.get('dialog').showModal(); this.get('fullName').focus(); } }
    close() { if (!this.busy) this.get('dialog').close(); }

    reset() {
        this.generation++;
        this.busy = false;
        this.get('form').reset();
        this.updateGroupHint();
        this.passwordVisible(false);
        this.clearErrors();
        this.get('error').hidden = true;
        this.controls(false);
        if (this.get('dialog').open) this.get('dialog').close();
    }

    controls(disabled) {
        this.get('fields').disabled = disabled;
        this.get('save').disabled = disabled || !this.admin;
        this.get('close').disabled = disabled;
        this.get('retry').disabled = disabled;
        this.get('loading').hidden = !disabled;
        this.get('dialog').setAttribute('aria-busy', String(disabled));
    }

    clearErrors() {
        this.fields().forEach(field => { field.setCustomValidity(''); field.removeAttribute('aria-invalid'); });
        for (const key of ['fullName', 'username', 'password', 'group']) this.get(`${key}-error`).hidden = true;
    }

    passwordVisible(visible) {
        this.get('password').type = visible ? 'text' : 'password';
        this.get('password-toggle').textContent = visible ? 'Verbergen' : 'Anzeigen';
        this.get('password-toggle').setAttribute('aria-label', visible ? 'Passwort verbergen' : 'Passwort anzeigen');
        this.get('password-toggle').setAttribute('aria-pressed', String(visible));
    }

    validate() {
        this.clearErrors();
        const password = this.get('password').value;
        if (password.length < 12 || new TextEncoder().encode(password).length > 72 || password.includes('\0')) {
            this.get('password').setCustomValidity('Bitte mindestens 12 Zeichen und maximal 72 Bytes verwenden.');
        }
        return this.get('form').reportValidity();
    }

    showError(error) {
        const key = { invalid_full_name: 'fullName', invalid_username: 'username', username_exists: 'username', invalid_password: 'password', invalid_group: 'group' }[error.code];
        if (key) {
            this.get(key).setAttribute('aria-invalid', 'true');
            this.get(`${key}-error`).textContent = error.message;
            this.get(`${key}-error`).hidden = false;
        }
        this.get('error-message').textContent = error.message;
        this.get('error').hidden = false;
        this.get('error').focus();
    }

    async save() {
        if (!this.admin || this.busy || !this.validate()) return;
        const generation = this.generation;
        this.busy = true;
        this.controls(true);
        this.get('error').hidden = true;
        const payload = Object.fromEntries(['fullName', 'username', 'password', 'group'].map(key => [key, this.get(key).value]));
        let created = false;
        try {
            const user = await this.api.request('/api/v1/admin/users', payload);
            if (generation !== this.generation) return;
            this.get('form').reset();
            this.get('dialog').close();
            this.root.querySelector('#users-success').textContent = `Benutzer ${user.username} angelegt.`;
            this.root.querySelector('#users-success').hidden = false;
            snackbar.show('Benutzer angelegt.', this.root.querySelector('#users-success'));
            created = true;
        } catch (error) {
            if (generation !== this.generation) return;
            if (error.code === 'invalid_csrf_token') await this.api.session().catch(() => {});
            if (generation !== this.generation) return;
            if (error.status === 401 || error.status === 403 && error.code !== 'invalid_csrf_token') {
                this.setAccess(false);
                await this.onChange();
                return;
            }
            this.showError(error);
        } finally {
            if (generation === this.generation) { this.busy = false; this.controls(false); }
        }
        if (created) await this.onChange();
    }
}
