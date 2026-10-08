export class AuthView {
    constructor(root) {
        this.root = root;
        this.form = root.querySelector('#auth-form');
    }

    get(id) { return this.root.querySelector(`#${id}`); }

    loading(message) {
        this.get('loading-state').lastChild.textContent = message;
        this.get('loading-state').hidden = false;
        this.get('error-state').hidden = true;
        this.get('form-fields').disabled = true;
        this.root.setAttribute('aria-busy', 'true');
    }

    ready() {
        this.get('loading-state').hidden = true;
        this.get('form-fields').disabled = false;
        this.root.setAttribute('aria-busy', 'false');
    }

    reset() {
        ['error-state', 'empty-state', 'success-state', 'success-login', 'create-user-link',
            'logout-button', 'another-user-button'].forEach(id => { this.get(id).hidden = true; });
        this.form.hidden = true;
    }

    error(error) {
        this.ready();
        this.get('error-message').textContent = error.message;
        this.get('error-state').hidden = false;
        this.get('retry-button').focus();
    }

    empty(title, message, action, href) {
        this.reset();
        this.get('empty-title').textContent = title;
        this.get('empty-message').textContent = message;
        this.get('empty-action').textContent = action;
        this.get('empty-action').href = href;
        this.get('empty-state').hidden = false;
    }

    success(title, message, controls) {
        this.reset();
        this.get('success-title').textContent = title;
        this.get('success-message').textContent = message;
        this.get('success-state').hidden = false;
        controls.forEach(id => { this.get(id).hidden = false; });
    }

    showForm(setup = false) {
        this.reset();
        this.form.hidden = false;
        const token = this.get('setup-token');
        if (token) {
            token.disabled = !setup;
            token.required = setup;
            this.get('setup-field').hidden = !setup;
        }
    }
}
