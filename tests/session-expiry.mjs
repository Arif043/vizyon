import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const apiSource = await readFile(new URL('../public/assets/js/auth/api.js', import.meta.url), 'utf8');
const { AuthApi } = await import(`data:text/javascript;base64,${Buffer.from(apiSource).toString('base64')}`);
const pageSource = await readFile(new URL('../public/assets/js/dashboard/page.js', import.meta.url), 'utf8');
const tick = () => new Promise(resolve => setImmediate(resolve));
const reply = (status, body) => new Response(JSON.stringify(body), { status });

test('dashboard API reports expiry once for any protected request, clears CSRF and stops later requests', async () => {
    let expired = 0, calls = 0;
    globalThis.fetch = async () => { calls++; return reply(401, { error: { code: 'login_required' } }); };
    const api = new AuthApi('/cms', () => expired++);
    api.csrfToken = 'previous-session';
    await assert.rejects(api.request('/api/v1/admin/statistics'), { status: 401 });
    await assert.rejects(api.request('/api/v1/admin/account/password', { password: 'not-sent' }), { status: 401 });
    assert.equal(expired, 1);
    assert.equal(api.csrfToken, '');
    assert.equal(calls, 1, 'An expired dashboard must not keep sending mutations.');
});

test('anonymous session refresh redirects, but fresh setup and auth-page login errors do not', async () => {
    let expired = 0;
    const api = new AuthApi('', () => expired++);
    globalThis.fetch = async () => reply(200, { data: { user: null, csrfToken: 'anonymous', registration: { setupAvailable: true } } });
    await api.session(); assert.equal(expired, 0);
    globalThis.fetch = async () => reply(200, { data: { user: null, csrfToken: 'anonymous', registration: { setupAvailable: false } } });
    await api.session(); assert.equal(expired, 1); assert.equal(api.csrfToken, '');
    globalThis.fetch = async () => reply(401, { error: { code: 'invalid_login' } });
    await assert.rejects(new AuthApi('').request('/api/v1/auth/login', {}), { code: 'invalid_login' });
    assert.equal(expired, 1);
});

test('permissions, CSRF errors, server errors and offline states are not session expiry', async () => {
    let expired = 0;
    const api = new AuthApi('', () => expired++);
    for (const [status, code] of [[403, 'forbidden'], [403, 'invalid_csrf_token'], [422, 'invalid_password'], [500, 'server_error']]) {
        globalThis.fetch = async () => reply(status, { error: { code } });
        await assert.rejects(api.request('/api/v1/admin/users'), { status });
    }
    globalThis.fetch = async () => { throw new TypeError('offline'); };
    await assert.rejects(api.request('/api/v1/admin/users'), /Verbindung/);
    assert.equal(expired, 0);
});

test('late successes cannot restore protected data after a concurrent request detects expiry', async () => {
    let complete;
    const api = new AuthApi('', () => {});
    globalThis.fetch = async path => path.endsWith('/slow') ? new Promise(resolve => { complete = resolve; }) : reply(401, {});
    const late = api.request('/slow');
    await assert.rejects(api.request('/expired'), { status: 401 });
    complete(reply(200, { data: { secret: 'stale', csrfToken: 'stale-csrf' } }));
    await assert.rejects(late, { status: 401 });
    assert.equal(api.csrfToken, '');
});

let sequence = 0;
async function dashboard({ user = null, setupAvailable = false, basePath = '', onboardingRequired = false, allowLeave = false } = {}) {
    const nodes = new Map(), calls = [], redirects = [], windowEvents = new EventTarget();
    const node = id => {
        if (!nodes.has(id)) nodes.set(id, Object.assign(new EventTarget(), { hidden: true, textContent: '', setAttribute() {}, focus() {} }));
        return nodes.get(id);
    };
    const root = Object.assign(new EventTarget(), { dataset: { basePath }, querySelector: id => node(id.slice(1)), setAttribute() {} });
    globalThis.location = { hash: '#content' };
    globalThis.window = Object.assign(windowEvents, { location: { replace: path => redirects.push(path) } });
    let failProtected = false;
    globalThis.fetch = async path => {
        calls.push(path);
        if (path.endsWith('/auth/session')) return reply(200, { data: { user, csrfToken: 'fixture', registration: { setupAvailable }, onboardingRequired } });
        if (failProtected) return reply(401, { error: { code: 'login_required' } });
        return reply(200, { data: { user, userCount: 1 } });
    };
    let api, disposed = false;
    class Component {
        load() {} setAccess() {} setUser() {} close() {} reset() {} clear() {} suspend() {}
        render() {} select() {} sync() {} allowLeave() { return allowLeave; }
        dirty = true; saving = true;
    }
    const dependencies = { requestedArea: () => 'content', editorAreas: ['content', 'blogs', 'appointments'], navArea: (hash, key) => key, renderArea() {}, guardPageLink() {}, applyAccess() {}, installRouting() {}, installPageNavigation() {},
        snackbar: { mount() {}, enable() {}, destroy() { disposed = true; } },
        initials: name => String(name).slice(0, 2).toUpperCase(),
        AuthApi: class extends AuthApi { constructor(...args) { super(...args); api = this; } } };
    for (const name of ['UserManagement', 'UserCreation', 'ApiTokens', 'GeneralSettings', 'SeoSettings', 'SocialProfiles',
        'Presentation', 'ContentLanguage', 'ContentBrowser', 'Statistics', 'AppointmentStatistics', 'BlogsOverview', 'GeneralContent', 'Campaigns', 'Appointments', 'FunnelArea', 'MobileNavigation',
        'RobotsSettings', 'LlmsSettings', 'MailTextsSettings', 'PasswordChange', 'SettingsPager', 'Emails']) dependencies[name] = Component;
    const key = `__expiryFixture${sequence++}`;
    globalThis[key] = dependencies;
    const source = pageSource.replace(/^import .*;\n/gm, '').replace('export function startDashboard',
        `const { ${Object.keys(dependencies).join(', ')} } = globalThis.${key};\nexport function startDashboard`);
    const { startDashboard } = await import(`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`);
    delete globalThis[key];
    startDashboard(root); await tick();
    return { root, api, node, redirects, calls, disposed: () => disposed,
        fail() { failProtected = true; }, unload() { const event = new Event('beforeunload', { cancelable: true }); windowEvents.dispatchEvent(event); return event.defaultPrevented; } };
}

test('anonymous dashboards redirect directly to login with deployment base path', async () => {
    const app = await dashboard({ basePath: '/cms' });
    assert.deepEqual(app.redirects, ['/cms/admin/login']);
    assert.equal(app.calls.some(path => path.endsWith('/dashboard')), false);
    assert.equal(app.disposed(), true);
});

test('expiry inside a child view disposes dialogs and bypasses dirty-form navigation prompts', async () => {
    const app = await dashboard({ user: { id: 1, admin: true, username: 'fixture', groupLabel: 'Admin' } });
    assert.equal(app.unload(), true, 'Ordinary navigation must still protect pending changes.');
    app.fail();
    await assert.rejects(app.api.request('/api/v1/admin/statistics'), { status: 401 });
    assert.deepEqual(app.redirects, ['/admin/login']);
    assert.equal(app.disposed(), true);
    assert.equal(app.unload(), false, 'Forced sign-in must not be blocked by unsavable changes.');
    assert.equal(app.node('account-username').textContent, '');
});

test('first setup and interrupted onboarding keep their registration destination', async () => {
    const fresh = await dashboard({ setupAvailable: true, basePath: '/cms' });
    assert.deepEqual(fresh.redirects, ['/cms/admin/register']);
    const pending = await dashboard({ user: { admin: true }, onboardingRequired: true });
    assert.deepEqual(pending.redirects, ['/admin/register']);
});

test('real dashboard logout still uses the shared cleanup and redirect', async () => {
    const app = await dashboard({ user: { id: 1, admin: true, username: 'fixture' }, basePath: '/cms', allowLeave: true });
    app.node('logout').dispatchEvent(new Event('click'));
    await tick();
    assert.deepEqual(app.redirects, ['/cms/admin/login']);
    assert.equal(app.disposed(), true);
    assert.equal(app.unload(), false);
});

test('a detached dashboard does not redirect a newly opened page after a late unauthorized response', async () => {
    const app = await dashboard({ user: { id: 1, admin: true, username: 'fixture' } });
    app.root.dispatchEvent(new Event('pageleave'));
    app.fail();
    await assert.rejects(app.api.request('/api/v1/dashboard'), { status: 401 });
    assert.deepEqual(app.redirects, []);
});
