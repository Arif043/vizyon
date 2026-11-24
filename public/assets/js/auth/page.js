import { AuthApi } from './api.js';
import { AuthView } from './view.js';
import { presentSession } from './registration.js';
import { installNavigation } from './navigation.js';
import { installPageNavigation } from '../page-navigation.js';
import { InstallationPresentation } from './presentation.js';

export function startAuthPage(root) {
const view = new AuthView(root);
const api = new AuthApi(root.dataset.basePath);
const onboarding = new InstallationPresentation(root, api, openDashboard);
let mode = root.dataset.mode;
let pendingMode = null;
let session;
let busy = false;
let redirecting = false;
let retry = initialize;

function openDashboard() {
    redirecting = true;
    pendingMode = null;
    window.location.replace(`${api.basePath}/admin`);
}

async function initialize(nextMode = mode) {
    if (busy || redirecting) return;
    const switching = nextMode !== mode;
    if (switching) root.setAttribute('data-mode-pending', '');
    else view.reset();
    session = null;
    await run('Zugang wird vorbereitet …', () => loadMode(nextMode, switching), initialize);
}

async function loadMode(nextMode, switching) {
    try {
        session = await api.session();
    } finally {
        if (switching) await view.transitionLayout(() => {
            mode = nextMode;
            view.setMode(mode, api.basePath);
            view.reset();
            view.ready();
            root.removeAttribute('data-mode-pending');
            view.get('page-title').focus({ preventScroll: true });
            if (session && !session.user) presentSession(view, session, mode, api.basePath);
        }, Boolean(session && !session.user));
    }
    if (session.user?.admin && session.onboardingRequired) return onboarding.open();
    if (mode === 'login' && session.user) return openDashboard();
    if (!switching || session.user) presentSession(view, session, mode, api.basePath);
}

async function run(message, operation, retryAction) {
    if (busy || redirecting) return;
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
        if (!redirecting) view.ready();
        if (!redirecting && pendingMode !== null) {
            const next = pendingMode;
            pendingMode = null;
            navigate(next);
        }
    }
}

function navigate(nextMode) {
    if (redirecting || onboarding.active) return;
    if (busy) { pendingMode = nextMode; return; }
    if (nextMode !== mode) initialize(nextMode);
}

function validate() {
    const password = view.get('password');
    password.setCustomValidity(mode === 'register' && (password.value.length < 12 || new TextEncoder().encode(password.value).length > 72)
        ? 'Bitte mindestens 12 Zeichen und maximal 72 Bytes verwenden.' : '');
    return view.form.reportValidity();
}

async function submit() {
    if (busy || redirecting || !session || !validate()) return;
    await run(mode === 'login' ? 'Anmeldung läuft …' : 'Zugang wird erstellt …', async () => {
        const payload = { username: view.get('username').value, password: view.get('password').value };
        if (mode === 'login') {
            const result = await api.request('/api/v1/auth/login', payload);
            view.form.reset();
            if (result.onboardingRequired) return onboarding.open();
            return openDashboard();
        }
        await register(payload);
    }, submit);
}

async function register(payload) {
    const setup = !session.user?.admin;
    payload.fullName = view.get('full-name').value;
    if (setup) payload.tablePrefix = view.get('table-prefix').value;
    if (!setup) payload.group = view.get('user-group').value;
    await api.request(setup ? '/api/v1/auth/setup' : '/api/v1/admin/users', payload, {}, setup ? 60000 : 12000);
    view.form.reset();
    view.resetValidation();
    if (setup) {
        session = null;
        try { await api.request('/api/v1/auth/login', { username: payload.username, password: payload.password }); }
        catch (error) {
            const loginUrl = `${api.basePath}/admin/login`;
            retry = () => window.location.replace(loginUrl);
            view.empty('Dein Zugang wurde erstellt.', 'Bitte melde dich mit deinem neuen Zugang an.', 'Zur Anmeldung', loginUrl);
            throw new Error(`Dein Zugang wurde erstellt, aber die automatische Anmeldung ist fehlgeschlagen. ${error.message}`);
        }
        return onboarding.open();
    }
    openDashboard();
}

async function logout() {
    await run('Abmeldung läuft …', async () => {
        await api.request('/api/v1/auth/logout', {});
        redirecting = true;
        pendingMode = null;
        window.location.replace(`${api.basePath}/admin/login`);
    }, logout);
}

view.form.addEventListener('submit', event => { event.preventDefault(); submit(); });
view.form.addEventListener('invalid', event => event.target.setAttribute('aria-invalid', 'true'), true);
view.form.addEventListener('input', event => {
    event.target.removeAttribute('aria-invalid');
    if (event.target.id === 'table-prefix') view.get('table-prefix-error').hidden = true;
    view.get('password').setCustomValidity('');
});
view.get('retry-button').addEventListener('click', () => retry());
view.get('logout-button').addEventListener('click', logout);
view.get('another-user-button').addEventListener('click', initialize);
root.querySelector('.password-toggle').addEventListener('click', event => {
    const visible = view.get('password').type === 'password';
    view.get('password').type = visible ? 'text' : 'password';
    event.currentTarget.setAttribute('aria-pressed', String(visible));
    event.currentTarget.setAttribute('aria-label', visible ? 'Passwort verbergen' : 'Passwort anzeigen');
    event.currentTarget.textContent = visible ? 'Verbergen' : 'Anzeigen';
});
const dispose = installNavigation(api.basePath, navigate);
root.addEventListener('pageleave', () => { dispose(); onboarding.dispose(); }, { once: true });
installPageNavigation();
initialize();
}
