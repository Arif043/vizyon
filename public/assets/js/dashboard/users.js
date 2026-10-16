import { userRow } from './user-row.js';
import { dialogs } from './action-dialog.js';
import { snackbar } from './snackbar.js';

/** Handles paginated membership management with explicit asynchronous states. */
export class UserManagement {
    constructor(root, api, onChange) {
        this.root = root;
        this.api = api;
        this.onChange = onChange;
        this.page = 1;
        this.busy = false;
        this.retry = () => this.load();
        this.get('users-retry').addEventListener('click', () => this.retry());
        this.get('users-previous').addEventListener('click', () => this.load(this.page - 1));
        this.get('users-next').addEventListener('click', () => this.load(this.page + 1));
        this.get('users-list').addEventListener('submit', event => {
            event.preventDefault();
            this.save(event.target);
        });
        this.get('users-list').addEventListener('click', event => {
            const button = event.target.closest('button[data-action="delete"]');
            if (button) this.delete(button.closest('form'));
        });
    }

    get(id) { return this.root.querySelector(`#${id}`); }

    controls(disabled) {
        this.root.querySelectorAll('input, select, button').forEach(control => { control.disabled = disabled; });
        this.root.setAttribute('aria-busy', String(disabled));
    }

    async run(operation, retry) {
        if (this.busy) return;
        this.busy = true;
        this.retry = retry;
        this.get('users-error').hidden = true;
        this.get('users-loading').hidden = false;
        this.controls(true);
        try { await operation(); }
        catch (error) { await this.error(error); }
        finally {
            this.busy = false;
            this.get('users-loading').hidden = true;
            this.controls(false);
            this.pagination();
        }
    }

    async error(error) {
        if (error.code === 'invalid_csrf_token') await this.api.session().catch(() => {});
        this.get('users-error-message').textContent = error.message;
        this.get('users-error').hidden = false;
        this.get('users-retry').disabled = false;
        this.get('users-retry').focus();
        if (error.status === 401 || error.status === 403) await this.onChange();
    }

    async load(page = this.page) {
        if (this.busy) return;
        await this.run(async () => {
            const data = await this.api.request(`/api/v1/admin/users?page=${page}`);
            this.page = data.page;
            this.pages = data.pages;
            this.get('users-list').replaceChildren(...data.users.map(user => userRow(user, data.groups)));
            this.get('users-empty').hidden = data.users.length !== 0;
        }, () => this.load(page));
        if (!this.busy && this.get('users-error').hidden && this.page > this.pages) await this.load(this.pages);
    }

    async save(form) {
        if (this.busy || !form.reportValidity()) return;
        this.get('users-success').hidden = true;
        const group = form.querySelector('select').value;
        const fullName = form.querySelector('input').value;
        await this.run(async () => {
            await this.api.request(`/api/v1/admin/users/${form.dataset.userId}`, { fullName, group });
            this.get('users-success').textContent = 'Benutzer gespeichert.';
            this.get('users-success').hidden = false;
            snackbar.show('Benutzer gespeichert.', this.get('users-success'));
            await this.onChange();
        }, () => this.save(form));
    }

    async delete(form) {
        if (this.busy || !await dialogs.confirm(`Benutzer ${form.dataset.username} endgültig löschen? Diese Aktion kann nicht rückgängig gemacht werden.`) || this.busy) return;
        this.get('users-success').hidden = true;
        await this.run(async () => {
            await this.api.request(`/api/v1/admin/users/${form.dataset.userId}/delete`, {});
            form.remove();
            this.get('users-success').textContent = 'Benutzer gelöscht.';
            this.get('users-success').hidden = false;
            snackbar.show('Benutzer gelöscht.', this.get('users-success'));
            await this.onChange();
        }, () => this.delete(form));
        if (this.get('users-error').hidden && !this.root.hidden) await this.load();
    }

    pagination() {
        this.get('users-pagination').hidden = !(this.pages > 1);
        this.get('users-page').textContent = `Seite ${this.page} von ${this.pages ?? 1}`;
        this.get('users-previous').disabled = this.page <= 1;
        this.get('users-next').disabled = this.page >= (this.pages ?? 1);
    }
}
