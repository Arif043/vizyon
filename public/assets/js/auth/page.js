import { AuthApi } from './api.js';
import { AuthView } from './view.js';
import { presentSession, signedIn } from './registration.js';
import { installNavigation } from './navigation.js';
import { installPageNavigation } from '../page-navigation.js';

export function startAuthPage(root) {
const view = new AuthView(root);
const api = new AuthApi(root.dataset.basePath);
let mode = root.dataset.mode;
let pendingMode = null;
let session;
let busy = false;
let retry = initialize;

async function initialize() {
    if (busy) return;
    view.reset();
    session = null;
    await run('Zugang wird vorbereitet …', async () => {
        session = await api.session();
        presentSession(view, session, mode, api.basePath);
    }, initialize);
}

async function run(message, operation, retryAction) {
    if (busy) return;
    busy = true;
    retry = retryAction;
    view.loading(message);
    try { await operation(); }
    catch (error) {
        if (error.code === 'invalid_csrf_token') await api.session().catch(() => {});
        if (error.code === 'setup_completed') retry = initialize;
        view.error(error);
    } finally {
        busy = false;
        view.ready();
        if (pendingMode !== null) {
            const next = pendingMode;
            pendingMode = null;
            navigate(next);
        }
    }
}

function navigate(nextMode) {
    if (busy) { pendingMode = nextMode; return; }
    mode = nextMode;
    view.setMode(mode, api.basePath);
    view.get('page-title').focus();
    initialize();
}

function validate() {
    const confirmation = view.get('password-confirmation');
    const password = view.get('password');
    if (mode === 'register') confirmation.setCustomValidity(password.value === confirmation.value ? '' : 'Die Passwörter stimmen nicht überein.');
    password.setCustomValidity(mode === 'register' && (password.value.length < 12 || new TextEncoder().encode(password.value).length > 72)
        ? 'Bitte mindestens 12 Zeichen und maximal 72 Bytes verwenden.' : '');
    return view.form.reportValidity();
}

async function submit() {
    if (busy || !session || !validate()) return;
    await run(mode === 'login' ? 'Anmeldung läuft …' : 'Zugang wird erstellt …', async () => {
        const payload = { email: view.get('email').value, password: view.get('password').value };
        if (mode === 'login') {
            const result = await api.request('/api/v1/auth/login', payload);
            view.form.reset();
            return signedIn(view, result.user);
        }
        await register(payload);
    }, submit);
}

async function register(payload) {
    const setup = !session.user?.admin;
    payload.fullName = view.get('full-name').value;
    if (!setup) payload.group = view.get('user-group').value;
    const user = await api.request(setup ? '/api/v1/auth/setup' : '/api/v1/admin/users', payload);
    view.form.reset();
    view.success(setup ? 'Dein Administrator ist bereit.' : 'Benutzer angelegt.', `Der Zugang für ${user.email} wurde erstellt.`,
        setup ? ['success-login'] : ['another-user-button']);
}

async function logout() {
    await run('Abmeldung läuft …', async () => {
        await api.request('/api/v1/auth/logout', {});
        session = await api.session();
        presentSession(view, session, mode, api.basePath);
    }, logout);
}

view.form.addEventListener('submit', event => { event.preventDefault(); submit(); });
view.form.addEventListener('invalid', event => event.target.setAttribute('aria-invalid', 'true'), true);
view.form.addEventListener('input', event => {
    event.target.removeAttribute('aria-invalid');
    view.get('password').setCustomValidity('');
    view.get('password-confirmation')?.setCustomValidity('');
});
view.get('retry-button').addEventListener('click', () => retry());
view.get('logout-button').addEventListener('click', logout);
view.get('another-user-button').addEventListener('click', initialize);
root.querySelector('.password-toggle').addEventListener('click', event => {
    const visible = view.get('password').type === 'password';
    view.get('password').type = visible ? 'text' : 'password';
    event.currentTarget.setAttribute('aria-pressed', String(visible));
    event.currentTarget.textContent = visible ? 'Verbergen' : 'Anzeigen';
});
const dispose = installNavigation(api.basePath, navigate);
root.addEventListener('pageleave', dispose, { once: true });
installPageNavigation();
initialize();
}
