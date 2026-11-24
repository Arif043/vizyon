export class AuthView {
    constructor(root) {
        this.root = root;
        this.form = root.querySelector('#auth-form');
    }

    get(id) { return this.root.querySelector(`#${id}`); }

    async transitionLayout(update, animate) {
        if (!animate || !document.startViewTransition || !window.matchMedia('(prefers-reduced-motion: no-preference)').matches) {
            update();
            return;
        }

        this.get('password').type = 'password';
        this.root.setAttribute('data-layout-transition', '');
        try {
            await document.startViewTransition(update).finished;
        } finally {
            this.root.removeAttribute('data-layout-transition');
        }
    }

    setMode(mode, basePath) {
        const login = mode === 'login';
        this.root.dataset.mode = mode;
        document.title = `${login ? 'Anmelden' : 'Registrieren'} · Vizyon CMS`;
        this.get('page-title').textContent = login ? 'Schön, dass du da bist.' : 'Dein Zugang beginnt hier.';
        this.get('page-intro').textContent = login ? 'Melde dich an und gib deinen Inhalten Raum.' : 'Richte deinen Zugang zur Website-Verwaltung ein.';
        this.configureForm(login, basePath);
        this.root.querySelectorAll('.access-nav a').forEach(link => {
            if (new URL(link.href).pathname === `${basePath}/admin/${mode}`) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
    }

    configureForm(login, basePath) {
        this.form.reset();
        this.form.action = `${basePath}/api/v1/auth/${login ? 'login' : 'setup'}`;
        this.root.querySelector('legend').textContent = login ? 'Anmelden' : 'Registrieren';
        this.get('full-name-field').hidden = login;
        this.get('full-name').disabled = login;
        this.get('full-name').required = !login;
        this.get('table-prefix-field').hidden = true;
        this.get('table-prefix').disabled = true;
        this.get('password').autocomplete = login ? 'current-password' : 'new-password';
        this.get('password-hint').textContent = login ? 'Verwende das Passwort deines CMS-Kontos.' : 'Mindestens 12 Zeichen';
        this.get('submit-button').firstChild.textContent = login ? 'Anmelden' : 'Zugang erstellen';
        this.get('form-caption').textContent = login ? 'Dein Zugang zur Website-Verwaltung.' : 'Der erste Zugang erhält Administratorrechte.';
        this.resetValidation();
    }

    resetValidation() {
        this.get('table-prefix-error').hidden = true;
        this.get('password').type = 'password';
        this.root.querySelector('.password-toggle').setAttribute('aria-pressed', 'false');
        this.root.querySelector('.password-toggle').setAttribute('aria-label', 'Passwort anzeigen');
        this.root.querySelector('.password-toggle').textContent = 'Anzeigen';
        this.form.querySelectorAll('input').forEach(input => {
            input.setCustomValidity('');
            input.removeAttribute('aria-invalid');
        });
    }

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
        this.resetValidation();
        ['error-state', 'empty-state', 'success-state', 'success-login', 'create-user-link', 'open-cms',
            'logout-button', 'another-user-button'].forEach(id => { this.get(id).hidden = true; });
        this.form.hidden = true;
        this.get('setup-progress').hidden = true;
    }

    error(error) {
        this.ready();
        if (error.fields?.tablePrefix) {
            this.get('table-prefix').setAttribute('aria-invalid', 'true');
            this.get('table-prefix-error').textContent = error.fields.tablePrefix;
            this.get('table-prefix-error').hidden = false;
        }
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

    showForm() {
        this.reset();
        this.form.hidden = false;
        this.get('group-field').hidden = true;
        this.get('user-group').disabled = true;
    }
}
