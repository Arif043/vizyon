import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { PasswordChange } from '../public/assets/js/dashboard/password-change.js';

function fixture(request = async () => ({ changed: true })) {
    const nodes = new Map();
    const node = id => {
        if (!nodes.has(id)) nodes.set(id, { value: '', hidden: true, disabled: false, events: {}, open: false,
            addEventListener(name, action) { this.events[name] = action; },
            setAttribute(name, value) { this[name] = value; }, removeAttribute(name) { delete this[name]; },
            focus() { this.focused = true; }, showModal() { this.open = true; },
            close() { this.open = false; this.events.close?.(); } });
        return nodes.get(id);
    };
    const root = { querySelector: selector => node(selector.slice(1)), addEventListener() {} };
    let accessLoss = 0, sessions = 0;
    const api = { basePath: '/cms', request, session: async () => { sessions++; } };
    const ui = new PasswordChange(root, api, async () => { accessLoss++; });
    ui.setUser({ id: 1, username: 'ada', admin: false });
    const fill = () => { node('password-currentPassword').value = 'old-password-123'; node('password-password').value = 'new-password-456'; };
    return { ui, node, api, fill, accessLoss: () => accessLoss, sessions: () => sessions };
}

test('every signed-in role has self-service without exposing administrator resets', () => {
    const { ui, node } = fixture();
    assert.equal(node('password-open').hidden, false);
    node('password-open').events.click();
    assert.equal(node('password-dialog').open, true); assert.equal(node('password-title').focused, true);
    assert.equal(node('password-currentPassword-field').hidden, false); assert.equal(node('password-currentPassword').required, true);
    assert.equal(node('password-form').action, '/cms/api/v1/admin/account/password');
    assert.equal(node('password-empty').hidden, false);
    ui.close(); ui.open({ id: 2, username: 'another' }); assert.equal(node('password-dialog').open, false);
});

test('administrator reset targets the selected user without requiring or sending their current password', async () => {
    let sent;
    const { ui, node, fill } = fixture(async (...args) => { sent = args; return { changed: true }; });
    ui.setUser({ id: 1, username: 'admin', admin: true });
    ui.open({ id: 3, username: 'moderator' }, node('target-action')); fill();
    assert.equal(node('password-currentPassword-field').hidden, true); assert.equal(node('password-currentPassword').required, false);
    assert.match(node('password-owner').textContent, /moderator/);
    await ui.save();
    assert.deepEqual(sent, ['/api/v1/admin/users/3/password', { password: 'new-password-456' }]);
    assert.equal(node('password-dialog').open, false); assert.equal(node('target-action').focused, true);
    assert.equal(node('password-password').value, ''); assert.equal(node('password-success').hidden, false);
});

test('self-change disables duplicate submissions, closing and visibility toggles until commit', async () => {
    let finish, count = 0;
    const { ui, node, fill } = fixture(() => { count++; return new Promise(resolve => { finish = resolve; }); });
    node('password-open').events.click(); fill(); const saving = ui.save();
    assert.equal(node('password-loading').hidden, false); assert.equal(node('password-fields').disabled, true);
    ui.close(); await ui.save(); node('password-password-toggle').events.click();
    assert.equal(node('password-dialog').open, true); assert.equal(count, 1); assert.equal(node('password-password').type, 'password');
    let prevented = false; node('password-dialog').events.cancel({ preventDefault() { prevented = true; } });
    assert.equal(prevented, true); assert.equal(node('password-dialog').open, true);
    prevented = false; node('password-dialog').events.keydown({ key: 'Escape', preventDefault() { prevented = true; } });
    assert.equal(prevented, true); assert.equal(node('password-dialog').closedby, 'none');
    finish({ changed: true }); await saving;
    assert.equal(node('password-loading').hidden, true); assert.equal(node('password-password').value, '');
    assert.equal(node('password-currentPassword').value, ''); assert.equal(node('password-open').focused, true);
});

test('the header action restores header focus after an administrator used a different account row', () => {
    const { ui, node } = fixture(); ui.setUser({ id: 1, username: 'admin', admin: true });
    ui.open({ id: 2, username: 'other' }, node('other-row')); ui.close(); node('other-row').focused = false;
    node('password-open').events.click(); assert.equal(node('password-currentPassword-field').hidden, false);
    ui.close(); assert.equal(node('password-open').focused, true); assert.equal(node('other-row').focused, false);
});

test('password errors retain inputs, identify the field and retry corrected values only on demand', async () => {
    const { ui, node, api, fill } = fixture(async () => { throw Object.assign(new Error('Passwort ist falsch.'), { status: 422, fields: { currentPassword: 'Aktuelles Passwort prüfen.' } }); });
    node('password-open').events.click(); fill(); await ui.save();
    assert.equal(node('password-error').hidden, false); assert.equal(node('password-error').focused, true);
    assert.equal(node('password-currentPassword')['aria-invalid'], 'true');
    assert.equal(node('password-password').value, 'new-password-456');
    node('password-currentPassword').value = 'correct-current-password'; node('password-form').events.input();
    assert.equal(node('password-currentPassword')['aria-invalid'], undefined);
    api.request = async (path, input) => { assert.equal(input.currentPassword, 'correct-current-password'); return { changed: true }; };
    await node('password-retry').events.click(); assert.equal(node('password-dialog').open, false);
});

test('empty, short, over-byte-limit and nul passwords never leave the browser', async () => {
    let count = 0; const { ui, node, fill } = fixture(async () => { count++; });
    node('password-open').events.click();
    for (const value of ['', 'short', '😀'.repeat(19), 'invalid\0password']) {
        fill(); node('password-password').value = value; await ui.save();
        assert.equal(node('password-password')['aria-invalid'], 'true');
    }
    fill(); node('password-currentPassword').value = ''; await ui.save();
    assert.equal(node('password-currentPassword')['aria-invalid'], 'true'); assert.equal(count, 0);
});

test('visibility is reversible and closing discards both sensitive values', () => {
    const { ui, node, fill } = fixture(); node('password-open').events.click(); fill();
    for (const key of ['password', 'currentPassword']) {
        node(`password-${key}-toggle`).events.click(); assert.equal(node(`password-${key}`).type, 'text');
        assert.equal(node(`password-${key}-toggle`)['aria-pressed'], 'true');
    }
    ui.close(); node('password-open').events.click();
    for (const key of ['password', 'currentPassword']) {
        assert.equal(node(`password-${key}`).value, ''); assert.equal(node(`password-${key}`).type, 'password');
        assert.equal(node(`password-${key}-toggle`)['aria-pressed'], 'false');
    }
});

test('logout invalidates pending responses and clears all sensitive controls', async () => {
    let finish; const { ui, node, fill } = fixture(() => new Promise(resolve => { finish = resolve; }));
    node('password-open').events.click(); fill(); const saving = ui.save(); ui.setUser(null);
    assert.equal(node('password-password').value, ''); assert.equal(node('password-currentPassword').value, '');
    assert.equal(node('password-open').hidden, true); assert.equal(node('password-dialog').open, false);
    finish({ changed: true }); await saving;
    assert.equal(node('password-success').hidden, true); assert.equal(node('password-dialog').open, false);
});

test('a late native close event cannot clear a newly opened password form', () => {
    const { ui, node, fill } = fixture(); node('password-open').events.click(); ui.close();
    node('password-open').events.click(); fill(); node('password-dialog').events.close();
    assert.equal(node('password-dialog').open, true); assert.equal(node('password-password').value, 'new-password-456');
});

test('expired CSRF refreshes once without replaying the password mutation', async () => {
    let requests = 0;
    const app = fixture(async () => { requests++; throw Object.assign(new Error('Sicherheitstoken erneuern.'), { status: 403, code: 'invalid_csrf_token' }); });
    app.node('password-open').events.click(); app.fill(); await app.ui.save();
    assert.equal(app.sessions(), 1); assert.equal(requests, 1); assert.equal(app.accessLoss(), 0);
    assert.equal(app.node('password-dialog').open, true); assert.equal(app.node('password-password').value, 'new-password-456');
});

test('permission changes close foreign-user dialogs and authentication failures refresh access', async () => {
    const app = fixture(async () => { throw Object.assign(new Error('Nicht erlaubt'), { status: 403 }); });
    app.ui.setUser({ id: 1, username: 'admin', admin: true }); app.ui.open({ id: 2, username: 'other' }); app.fill();
    app.ui.setUser({ id: 1, username: 'admin', admin: false });
    assert.equal(app.node('password-dialog').open, false); assert.equal(app.node('password-password').value, '');
    app.node('password-open').events.click(); app.fill(); await app.ui.save();
    assert.equal(app.accessLoss(), 1); assert.equal(app.node('password-password').value, '');
});

test('CSRF refresh that discovers an expired session clears secrets immediately', async () => {
    const app = fixture(async () => { throw Object.assign(new Error('Token abgelaufen'), { status: 403, code: 'invalid_csrf_token' }); });
    app.api.session = async () => ({ user: null });
    app.node('password-open').events.click(); app.fill(); await app.ui.save();
    assert.equal(app.accessLoss(), 1); assert.equal(app.node('password-dialog').open, false);
    assert.equal(app.node('password-password').value, ''); assert.equal(app.node('password-currentPassword').value, '');
});

test('templates offer linked labels, autocomplete, no repetition and adjacent explicit dialog actions', async () => {
    const template = await readFile(new URL('../templates/dashboard/password-change.php', import.meta.url), 'utf8');
    assert.match(template, /<dialog[^>]*aria-labelledby="password-title"/);
    assert.match(template, /current-password/); assert.match(template, /new-password/);
    assert.match(template, /id="password-empty"/); assert.match(template, /role="status"/); assert.match(template, /role="alert"/);
    assert.match(template, /form="password-form"/); assert.match(template, /aria-controls="password-<\?= \$key \?>"/);
    assert.doesNotMatch(template, /confirmation|Passwort wiederholen|style=/);
    const page = await readFile(new URL('../templates/dashboard/index.php', import.meta.url), 'utf8');
    assert.match(page, /id="password-open"[^>]*aria-controls="password-dialog"/);
});
