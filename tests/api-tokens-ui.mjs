import { dialogs } from '../public/assets/js/dashboard/action-dialog.js';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { ApiTokens } from '../public/assets/js/dashboard/api-tokens.js';

const user = { username: 'technical', fullName: 'Integration', groupLabel: 'Redakteur' };
const token = { id: 'a'.repeat(32), name: '<script>integration</script>', status: 'active', expiresAt: '2027-01-01T00:00:00Z', lastUsedAt: null };
function fixture(request = async () => ({ user, tokens: [] })) {
    const nodes = new Map();
    const element = () => ({ children: [], events: {}, hidden: true, value: '', disabled: false,
        addEventListener(key, callback) { this.events[key] = callback; },
        append(...children) { this.children.push(...children); }, replaceChildren(...children) { this.children = children; },
        setAttribute(key, value) { this[key] = value; }, removeAttribute(key) { delete this[key]; },
        showModal() { this.open = true; }, close() { this.open = false; this.events.close?.(); },
        querySelectorAll() { return this.children.flatMap(item => item.children).filter(item => item.type === 'button'); },
        focus() { this.focused = true; }, select() { this.selected = true; }, reset() {}, reportValidity() { return true; },
    });
    const get = key => { if (!nodes.has(key)) nodes.set(key, element()); return nodes.get(key); };
    const root = { querySelector: selector => get(selector.slice(1)), addEventListener() {} };
    globalThis.document = { createElement: element };
    globalThis.window = {}; dialogs.confirm = () => true;
    const api = { request, session: async () => {} };
    const view = new ApiTokens(root, api); view.setAccess(true);
    return { view, get: key => get(`api-tokens-${key}`), api, trigger: element() };
}

test('token dialog exposes loading, empty, error with retry and text-only list states', async () => {
    let complete;
    const app = fixture(() => new Promise(resolve => { complete = resolve; }));
    const loading = app.view.open('7', app.trigger);
    assert.equal(app.get('loading').hidden, false);
    complete({ user, tokens: [] }); await loading;
    assert.equal(app.get('empty').hidden, false);
    assert.equal(app.get('content').hidden, false);
    app.api.request = async () => { throw new Error('Netzwerkfehler'); };
    await app.view.load();
    assert.equal(app.get('error').hidden, false);
    assert.equal(app.get('error').focused, true);
    app.api.request = async () => ({ user, tokens: [token] });
    await app.get('retry').events.click();
    assert.equal(app.get('error').hidden, true);
    assert.equal(app.get('empty').hidden, true);
    assert.equal(app.get('list').children[0].children[0].textContent, token.name);
    assert.equal(app.get('loading').hidden, true);
});

test('creation submits the user-bound payload once, prevents close and shows a one-time secret', async () => {
    const app = fixture(); await app.view.open('7', app.trigger);
    const calls = []; let complete;
    app.api.request = (...args) => { calls.push(args); return new Promise(resolve => { complete = resolve; }); };
    app.get('name').value = 'ERP'; app.get('expiresAt').value = '2027-01-01';
    const saving = app.view.create();
    app.view.close(); await app.view.create();
    assert.equal(app.get('dialog').open, true);
    assert.equal(app.get('close').disabled, true);
    assert.equal(calls.length, 1);
    assert.deepEqual(calls[0], ['/api/v1/admin/users/7/tokens', { name: 'ERP', expiresAt: '2027-01-01T23:59:59Z' }]);
    complete({ token, plainToken: 'one-time-test-secret' }); await saving;
    assert.equal(app.get('secret').value, 'one-time-test-secret');
    assert.equal(app.get('issued').hidden, false);
    assert.equal(app.get('secret').focused, true);
    assert.equal(app.get('create-section').open, false);
    app.view.close();
    assert.equal(app.get('secret').value, '');
    assert.equal(app.get('issued').hidden, true);
    assert.equal(app.trigger.focused, true);
    app.api.request = async () => ({ user, tokens: [token] });
    await app.view.open('7', app.trigger);
    assert.equal(app.get('create-section').open, true);
});

test('failed creation keeps corrected inputs; retry reloads instead of duplicating credentials', async () => {
    const calls = []; const app = fixture(); await app.view.open('7', app.trigger);
    app.get('name').value = 'ERP'; app.get('expiresAt').value = '2027-01-01';
    app.api.request = async (path, payload) => {
        calls.push(payload);
        if (payload) throw Object.assign(new Error('Bitte Ablauf prüfen'), { fields: { expiresAt: 'Ungültiges Datum' } });
        return { user, tokens: [] };
    };
    await app.view.create();
    assert.equal(app.get('name').value, 'ERP');
    assert.equal(app.get('expiresAt')['aria-invalid'], 'true');
    await app.get('retry').events.click();
    assert.equal(calls.filter(Boolean).length, 1);
});

test('revocation requires confirmation and posts only to the selected token', async () => {
    const calls = []; const app = fixture(); await app.view.open('7', app.trigger);
    app.api.request = async (...args) => { calls.push(args); return { user, tokens: [{ ...token, status: 'revoked' }] }; };
    dialogs.confirm = () => false; await app.view.revoke(token); assert.equal(calls.length, 0);
    dialogs.confirm = () => true; await app.view.revoke(token);
    assert.deepEqual(calls[0], [`/api/v1/admin/users/7/tokens/${token.id}/revoke`, {}]);
    assert.equal(app.get('success').hidden, false);
    assert.equal(app.get('list').children[0].children.length, 2);
});

test('logout clears secrets and invalidates late responses; non-admins cannot open the dialog', async () => {
    let complete; const app = fixture(); await app.view.open('7', app.trigger);
    app.api.request = () => new Promise(resolve => { complete = resolve; });
    const loading = app.view.load();
    app.get('secret').value = 'sensitive'; app.view.setAccess(false);
    complete({ user, tokens: [token] }); await loading;
    assert.equal(app.get('secret').value, '');
    assert.equal(app.get('content').hidden, true);
    assert.equal(app.get('list').children.length, 0);
    await app.view.open('7', app.trigger);
    assert.equal(app.get('dialog').open, false);
});

test('token template has accessible labels and a readonly one-time value without inline styles', async () => {
    const source = await readFile(new URL('../templates/dashboard/api-tokens.php', import.meta.url), 'utf8');
    assert.match(source, /<dialog[^>]*aria-labelledby="api-tokens-title"/);
    assert.match(source, /<textarea[^>]*id="api-tokens-secret"[^>]*readonly/);
    assert.doesNotMatch(source, /style="/);
    for (const field of ['name', 'expiresAt', 'secret']) assert.match(source, new RegExp(`for="api-tokens-${field}"`));
});

test('lost administrator access clears secrets and does not offer an ineffective retry', async () => {
    const app = fixture(); await app.view.open('7', app.trigger);
    app.get('secret').value = 'sensitive';
    app.api.request = async () => { throw Object.assign(new Error('Administratorrechte erforderlich'), { status: 403 }); };
    await app.view.load();
    assert.equal(app.get('secret').value, '');
    assert.equal(app.get('content').hidden, true);
    assert.equal(app.get('error').hidden, false);
    assert.equal(app.get('retry').hidden, true);
    assert.equal(app.get('close').disabled, false);
});

test('copy requires an issued token, reports success and does not persist the secret', async () => {
    const app = fixture(); await app.view.open('7', app.trigger);
    const copied = [];
    Object.defineProperty(globalThis, 'navigator', { configurable: true, value: { clipboard: { writeText: async value => copied.push(value) } } });
    await app.view.copySecret(); assert.equal(copied.length, 0);
    app.get('secret').value = 'test-only-secret'; app.get('issued').hidden = false;
    await app.get('copy').events.click();
    assert.deepEqual(copied, ['test-only-secret']);
    assert.match(app.get('copy-status').textContent, /Token kopiert/);
    assert.equal(app.get('copy-status').hidden, false);
    assert.equal(app.get('copy').disabled, false);
    app.view.close();
    assert.equal(app.get('copy').disabled, true);
    assert.equal(app.get('copy-status').textContent, '');
});

test('denied clipboard access selects the token and offers manual copy or retry', async () => {
    const app = fixture(); await app.view.open('7', app.trigger);
    Object.defineProperty(globalThis, 'navigator', { configurable: true, value: {} });
    app.get('secret').value = 'test-only-secret'; app.get('issued').hidden = false;
    await app.view.copySecret();
    assert.equal(app.get('secret').selected, true);
    assert.match(app.get('copy-status').textContent, /manuell kopieren/);
    assert.equal(app.get('copy').disabled, false);
});

test('closing during a pending clipboard operation cannot restore the secret or stale feedback', async () => {
    const app = fixture(); await app.view.open('7', app.trigger);
    let complete;
    Object.defineProperty(globalThis, 'navigator', { configurable: true, value: { clipboard: { writeText: () => new Promise(resolve => { complete = resolve; }) } } });
    app.get('secret').value = 'test-only-secret'; app.get('issued').hidden = false;
    const copying = app.view.copySecret();
    assert.equal(app.get('copy').disabled, true);
    app.view.close(); complete(); await copying;
    assert.equal(app.get('secret').value, '');
    assert.equal(app.get('copy-status').hidden, true);
    assert.equal(app.get('copy').disabled, true);
});
