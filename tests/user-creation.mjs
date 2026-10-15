import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { UserCreation } from '../public/assets/js/dashboard/user-creation.js';

function fixture(request = async () => ({ username: 'ada' })) {
    const nodes = new Map();
    const node = id => {
        if (!nodes.has(id)) nodes.set(id, {
            value: '', hidden: true, disabled: false, open: false, handlers: {},
            addEventListener(name, handler) { this.handlers[name] = handler; },
            setAttribute(name, value) { this[name] = value; },
            removeAttribute(name) { delete this[name]; },
            setCustomValidity(message) { this.validationMessage = message; },
            reportValidity() { return !fields.some(field => field.validationMessage); },
            focus() { this.focused = true; },
            showModal() { this.open = true; },
            close() { this.open = false; this.handlers.close?.(); },
            reset() { fields.forEach(field => { field.value = ''; field.validationMessage = ''; }); },
        });
        return nodes.get(id);
    };
    const fields = ['fullName', 'username', 'password', 'group'].map(key => node(`create-user-${key}`));
    const root = { querySelector: selector => node(selector.slice(1)), querySelectorAll: () => fields };
    let refreshes = 0;
    const api = { request, session: async () => {} };
    const creation = new UserCreation(root, api, async () => { refreshes++; });
    for (const [key, value] of Object.entries({ fullName: 'Ada Lovelace', username: 'ada', password: 'a-long-test-password', group: 'editor' })) node(`create-user-${key}`).value = value;
    creation.setAccess(true);
    return { creation, node, api, refreshes: () => refreshes };
}

test('dashboard creation uses a dialog button rather than the registration landing page', async () => {
    const template = await readFile(new URL('../templates/dashboard/panels.php', import.meta.url), 'utf8');
    assert.match(template, /<button[^>]*id="add-user"[^>]*aria-controls="create-user-dialog"/);
    assert.doesNotMatch(template, /<a[^>]*id="add-user"/);
    const app = fixture();
    app.node('add-user').handlers.click();
    assert.equal(app.node('create-user-dialog').open, true);
    assert.equal(app.node('create-user-fullName').focused, true);
    app.creation.close();
    assert.equal(app.node('add-user').focused, true);
});

test('AJAX creation blocks duplicate submits and closing, then refreshes the list', async () => {
    let resolve;
    const calls = [];
    const app = fixture((...args) => { calls.push(args); return new Promise(done => { resolve = done; }); });
    app.creation.open();
    const saving = app.creation.save();
    assert.equal(app.node('create-user-loading').hidden, false);
    assert.equal(app.node('create-user-fields').disabled, true);
    app.node('create-user-password-toggle').handlers.click();
    assert.equal(app.node('create-user-password').type, 'password', 'Visibility stays unchanged while saving.');
    app.creation.close();
    assert.equal(app.node('create-user-dialog').open, true);
    await app.creation.save();
    assert.equal(calls.length, 1);
    assert.deepEqual(calls[0], ['/api/v1/admin/users', { fullName: 'Ada Lovelace', username: 'ada', password: 'a-long-test-password', group: 'editor' }]);
    resolve({ username: 'ada' });
    await saving;
    assert.equal(app.node('create-user-dialog').open, false);
    assert.equal(app.node('create-user-password').value, '');
    assert.equal(app.node('users-success').hidden, false);
    assert.equal(app.node('create-user-loading').hidden, true);
    assert.equal(app.refreshes(), 1);
});

test('errors retain inputs, mark the field and retry the latest corrected values', async () => {
    const app = fixture(async () => { throw Object.assign(new Error('Benutzername bereits vergeben'), { code: 'username_exists', status: 409 }); });
    app.creation.open();
    await app.creation.save();
    assert.equal(app.node('create-user-error').hidden, false);
    assert.equal(app.node('create-user-username')['aria-invalid'], 'true');
    assert.equal(app.node('create-user-password').value, 'a-long-test-password');
    assert.equal(app.node('create-user-error').focused, true);
    app.node('create-user-username').value = 'new';
    app.api.request = async (path, payload) => { assert.equal(payload.username, 'new'); return { username: payload.username }; };
    await app.node('create-user-retry').handlers.click();
    assert.equal(app.node('users-success').hidden, false);
});

test('password length and UTF-8 byte limits are checked before sending', async () => {
    let calls = 0;
    const app = fixture(async () => { calls++; });
    app.node('create-user-password').value = 'short';
    await app.creation.save();
    assert.equal(calls, 0);
    app.node('create-user-password').value = '😀'.repeat(20);
    await app.creation.save();
    assert.equal(calls, 0);
    assert.match(app.node('create-user-password').validationMessage, /72/);
});

test('password visibility is reversible, retains its value and resets on dialog close', () => {
    const app = fixture();
    const password = app.node('create-user-password');
    const toggle = app.node('create-user-password-toggle');
    app.creation.open();
    assert.equal(password.type, 'password');
    toggle.handlers.click();
    assert.equal(password.type, 'text');
    assert.equal(toggle['aria-pressed'], 'true');
    assert.equal(toggle['aria-label'], 'Passwort verbergen');
    assert.equal(password.value, 'a-long-test-password');
    toggle.handlers.click();
    assert.equal(password.type, 'password');
    toggle.handlers.click();
    app.creation.close();
    app.creation.open();
    assert.equal(password.type, 'password');
    assert.equal(toggle['aria-pressed'], 'false');
    assert.equal(toggle.textContent, 'Anzeigen');
});

test('both registration templates omit repeated passwords and expose a visibility button', async () => {
    for (const name of ['dashboard/user-creation', 'auth/form']) {
        const template = await readFile(new URL(`../templates/${name}.php`, import.meta.url), 'utf8');
        assert.doesNotMatch(template, /confirmation|Passwort bestätigen|Passwort wiederholen/);
        assert.doesNotMatch(template, /type="email"|name="email"|'email'\s*=>/);
        assert.match(template, /Benutzername/);
        assert.match(template, /type="button"[^>]*aria-controls="(?:create-user-)?password"[^>]*aria-label="Passwort anzeigen"[^>]*aria-pressed="false"/);
    }
});

test('revoked access clears secrets and ignores late responses', async () => {
    let resolve;
    const app = fixture(() => new Promise(done => { resolve = done; }));
    app.creation.open();
    app.node('create-user-password-toggle').handlers.click();
    const saving = app.creation.save();
    app.creation.setAccess(false);
    assert.equal(app.node('create-user-dialog').open, false);
    assert.equal(app.node('create-user-password').value, '');
    assert.equal(app.node('create-user-password').type, 'password');
    resolve({ username: 'ada' });
    await saving;
    assert.equal(app.refreshes(), 0);
    app.creation.open();
    assert.equal(app.node('create-user-dialog').open, false);
});

test('an expired CSRF token refreshes without losing inputs or posting automatically', async () => {
    let refreshes = 0;
    let calls = 0;
    const app = fixture(async () => { calls++; throw Object.assign(new Error('Sitzung bitte erneut bestätigen'), { code: 'invalid_csrf_token', status: 403 }); });
    app.api.session = async () => { refreshes++; };
    app.creation.open();
    await app.creation.save();
    assert.equal(refreshes, 1);
    assert.equal(calls, 1);
    assert.equal(app.node('create-user-dialog').open, true);
    assert.equal(app.node('create-user-password').value, 'a-long-test-password');
    assert.equal(app.node('create-user-error').hidden, false);
    assert.equal(app.node('create-user-fields').disabled, false);
});

test('server-side permission denial closes the editor and refreshes dashboard access', async () => {
    const app = fixture(async () => { throw Object.assign(new Error('Nicht erlaubt'), { status: 403 }); });
    app.creation.open();
    await app.creation.save();
    assert.equal(app.node('create-user-dialog').open, false);
    assert.equal(app.node('create-user-password').value, '');
    assert.equal(app.refreshes(), 1);
    assert.equal(app.creation.admin, false);
});
