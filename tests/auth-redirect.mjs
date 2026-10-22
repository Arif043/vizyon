import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const source = await readFile(new URL('../public/assets/js/auth/page.js', import.meta.url), 'utf8');
const registration = await readFile(new URL('../public/assets/js/auth/registration.js', import.meta.url), 'utf8');
const { presentSession } = await import(`data:text/javascript;base64,${Buffer.from(registration).toString('base64')}`);
const tick = () => new Promise(resolve => setImmediate(resolve));
let sequence = 0;

async function fixture({ mode = 'login', user = null, setup = false, onboardingRequired = false, basePath = '', fail } = {}) {
    const calls = [], redirects = [], errors = [], slides = [], nodes = new Map();
    let completeSetup;
    const node = id => {
        if (!nodes.has(id)) nodes.set(id, { value: '', firstChild: {}, handlers: {},
            addEventListener(name, callback) { this.handlers[name] = callback; },
            setCustomValidity() {}, focus() {} });
        return nodes.get(id);
    };
    const form = node('form');
    form.reportValidity = () => true;
    form.reset = () => { for (const field of nodes.values()) field.value = ''; };
    const view = { form, get: node,
        reset() { form.hidden = true; }, resetValidation() {}, loading() {}, ready() {},
        showForm() { form.hidden = false; },
        empty(...args) { form.hidden = true; this.emptyState = args; },
        error(error) { errors.push(error.message); },
        success() { assert.fail('Successful authentication must not render an interstitial.'); },
    };
    const api = { basePath,
        async session() { return { user, onboardingRequired, registration: { setupAvailable: setup } }; },
        async request(path, payload) {
            calls.push({ path, payload: { ...payload } });
            if (fail?.(path)) throw new Error('Verbindung fehlgeschlagen.');
            return { user: { username: payload.username }, onboardingRequired };
        },
    };
    const root = { dataset: { mode, basePath }, querySelector: () => node('toggle'), addEventListener() {} };
    globalThis.window = { location: { replace: path => redirects.push(path) } };
    const key = `__authRedirectFixture${sequence++}`;
    globalThis[key] = { AuthApi: class { constructor() { return api; } },
        AuthView: class { constructor() { return view; } }, presentSession,
        InstallationPresentation: class {
            constructor(root, api, complete) { completeSetup = complete; }
            async open() { this.active = true; form.hidden = true; slides.push('presentation'); }
            dispose() {}
        },
        installNavigation: () => () => {}, installPageNavigation() {} };
    const moduleSource = source.replace(/^import .*;\n/gm, '')
        .replace('export function startAuthPage', `const { AuthApi, AuthView, presentSession, InstallationPresentation, installNavigation, installPageNavigation } = globalThis.${key};\nexport function startAuthPage`);
    const { startAuthPage } = await import(`data:text/javascript;base64,${Buffer.from(moduleSource).toString('base64')}`);
    delete globalThis[key];
    startAuthPage(root);
    await tick();
    return { calls, redirects, errors, slides, view, node, completeSetup: () => completeSetup(),
        async submit() {
            node('username').value = 'test-account';
            node('password').value = 'test-password-long';
            node('full-name').value = 'Test Account';
            node('user-group').value = 'editor';
            node('table-prefix').value = 'test_';
            form.handlers.submit({ preventDefault() {} });
            await tick();
        },
        async retry() { node('retry-button').handlers.click(); await tick(); },
    };
}

test('login redirects directly to the dashboard and clears credentials', async () => {
    const app = await fixture({ basePath: '/cms' });
    await app.submit();
    assert.deepEqual(app.redirects, ['/cms/admin']);
    assert.deepEqual(app.calls.map(call => call.path), ['/api/v1/auth/login']);
    assert.equal(app.node('password').value, '');
});

test('an authenticated visitor leaves the login page immediately', async () => {
    const app = await fixture({ user: { username: 'existing', admin: true } });
    assert.deepEqual(app.redirects, ['/admin']);
    assert.equal(app.calls.length, 0);
});

test('first registration signs in the administrator and opens the website slide before the dashboard', async () => {
    const app = await fixture({ mode: 'register', setup: true });
    await app.submit();
    assert.deepEqual(app.calls.map(call => call.path), ['/api/v1/auth/setup', '/api/v1/auth/login']);
    assert.equal(app.calls[1].payload.username, app.calls[0].payload.username);
    assert.equal(app.calls[1].payload.password, app.calls[0].payload.password);
    assert.equal(app.calls[0].payload.tablePrefix, 'test_');
    assert.equal(Object.hasOwn(app.calls[1].payload, 'tablePrefix'), false);
    assert.deepEqual(app.redirects, []);
    assert.deepEqual(app.slides, ['presentation']);
    assert.equal(app.node('password').value, '');
    app.completeSetup();
    assert.deepEqual(app.redirects, ['/admin']);
});

test('an interrupted installation resumes after reload or a new login, without creating another account', async () => {
    for (const mode of ['login', 'register']) {
        const app = await fixture({ mode, user: { admin: true }, onboardingRequired: true });
        assert.deepEqual(app.slides, ['presentation']);
        assert.deepEqual(app.redirects, []);
        assert.equal(app.calls.length, 0);
    }
    const app = await fixture({ onboardingRequired: true });
    await app.submit();
    assert.deepEqual(app.slides, ['presentation']);
    assert.deepEqual(app.redirects, []);
});

test('admin user creation preserves the existing session without another login', async () => {
    const app = await fixture({ mode: 'register', user: { admin: true } });
    assert.deepEqual(app.redirects, []);
    await app.submit();
    assert.deepEqual(app.calls.map(call => call.path), ['/api/v1/admin/users']);
    assert.equal(app.calls[0].payload.group, 'editor');
    assert.equal(Object.hasOwn(app.calls[0].payload, 'tablePrefix'), false);
    assert.deepEqual(app.redirects, ['/admin']);
});

test('failed automatic login offers login without retrying setup or retaining the password', async () => {
    const app = await fixture({ mode: 'register', setup: true, basePath: '/cms',
        fail: path => path === '/api/v1/auth/login' });
    await app.submit();
    assert.deepEqual(app.redirects, []);
    assert.match(app.errors[0], /Zugang wurde erstellt/);
    assert.equal(app.view.form.hidden, true);
    assert.equal(app.node('password').value, '');
    await app.retry();
    assert.deepEqual(app.redirects, ['/cms/admin/login']);
    assert.equal(app.calls.filter(call => call.path === '/api/v1/auth/setup').length, 1);
});

test('failed login stays on the form with an actionable error', async () => {
    const app = await fixture({ fail: () => true });
    await app.submit();
    assert.deepEqual(app.redirects, []);
    assert.equal(app.view.form.hidden, false);
    assert.equal(app.errors.length, 1);
});

test('failed registration never attempts a login or redirect', async () => {
    const app = await fixture({ mode: 'register', setup: true, fail: () => true });
    await app.submit();
    assert.deepEqual(app.calls.map(call => call.path), ['/api/v1/auth/setup']);
    assert.deepEqual(app.redirects, []);
    assert.equal(app.view.form.hidden, false);
});
