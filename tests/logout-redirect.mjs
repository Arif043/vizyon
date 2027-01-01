import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const source = await readFile(new URL('../public/assets/js/dashboard/page.js', import.meta.url), 'utf8');
const logout = source.slice(source.indexOf('    async function logout() {'), source.indexOf('    installRouting('));
const createLogout = new Function('customGeneral', 'content', 'campaigns', 'appointments', 'downloads', 'emails', 'run', 'api', 'guest', 'window', `${logout}\nreturn logout;`);

function fixture({ basePath = '', failure = false, allow = true } = {}) {
    const events = [], errors = [];
    const guard = { async allowLeave() { return allow; } };
    const api = { basePath, async request(path, payload) {
        events.push(['request', path, payload]);
        if (failure) throw new Error('Verbindung fehlgeschlagen.');
    } };
    const run = async operation => { try { await operation(); } catch (error) { errors.push(error.message); } };
    const browser = { location: { replace: path => events.push(['redirect', path]) } };
    // guest() now owns both cleanup and redirect for logout and session expiry.
    const action = createLogout(guard, guard, guard, guard, guard, guard, run, api,
        () => { events.push(['clear-protected-content']); browser.location.replace(`${basePath}/admin/login`); }, browser);
    return { action, events, errors };
}

test('successful logout clears protected content and directly replaces the page with login', async () => {
    const app = fixture();
    await app.action();
    assert.deepEqual(app.events, [
        ['request', '/api/v1/auth/logout', {}], ['clear-protected-content'], ['redirect', '/admin/login'],
    ]);
});

test('logout redirect respects a deployment subdirectory', async () => {
    const app = fixture({ basePath: '/cms' });
    await app.action();
    assert.deepEqual(app.events.at(-1), ['redirect', '/cms/admin/login']);
});

test('failed logout does not redirect or clear the active dashboard', async () => {
    const app = fixture({ failure: true });
    await app.action();
    assert.deepEqual(app.events, [['request', '/api/v1/auth/logout', {}]]);
    assert.equal(app.errors.length, 1);
});

test('cancelling the unsaved changes prompt does not log out or navigate', async () => {
    const app = fixture({ allow: false });
    await app.action();
    assert.deepEqual(app.events, []);
});
