export class AuthView {
    constructor(root) {
        this.root = root;
        this.form = root.querySelector('#auth-form');
    }

    get(id) { return this.root.querySelector(`#${id}`); }

    setMode(mode, basePath) {
        const login = mode === 'login';
        this.root.dataset.mode = mode;
        document.title = `${login ? 'Anmelden' : 'Registrieren'} · Vizyon CMS`;
        this.get('page-title').textContent = login ? 'Schön, dass du da bist.' : 'Dein Zugang beginnt hier.';
        this.get('page-intro').textContent = login ? 'Melde dich an und gib deinen Inhalten Raum.' : 'Richte deinen Zugang zur Website-Verwaltung ein.';
        this.configureForm(login, basePath);
        this.root.querySelectorAll('.access-nav a').forEach(link => {
            if (new URL(link.href).pathname === `${basePath}/${mode}`) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
    }

    configureForm(login, basePath) {
        this.form.reset();
        this.form.action = `${basePath}/api/v1/auth/${login ? 'login' : 'setup'}`;
        this.root.querySelector('legend').textContent = login ? 'Anmelden' : 'Registrieren';
        this.get('confirmation-field').hidden = login;
        this.get('password-confirmation').disabled = login;
        this.get('password-confirmation').required = !login;
        this.get('password').autocomplete = login ? 'current-password' : 'new-password';
        this.get('password-hint').textContent = login ? 'Verwende das Passwort deines CMS-Kontos.' : 'Mindestens 12 Zeichen, maximal 72 Bytes.';
        this.get('submit-button').firstChild.textContent = login ? 'Anmelden' : 'Zugang erstellen';
        this.get('form-caption').textContent = login ? 'Dein Zugang zur Website-Verwaltung.' : 'Der erste Zugang erhält Administratorrechte.';
        this.resetValidation();
    }

    resetValidation() {
        this.get('password').type = 'password';
        this.root.querySelector('.password-toggle').setAttribute('aria-pressed', 'false');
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

<<<<<<< HEAD
    showForm() {
        this.reset();
        this.form.hidden = false;
=======
    showForm(setup = false) {
        this.reset();
        this.form.hidden = false;
        const token = this.get('setup-token');
        if (token) {
            token.disabled = !setup;
            token.required = setup;
            this.get('setup-field').hidden = !setup;
        }
>>>>>>> 8aae8b8271a2342c0c275c3944899399a8fc8d2c
    }
}
