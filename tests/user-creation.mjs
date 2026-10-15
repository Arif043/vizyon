import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { UserCreation } from '../public/assets/js/dashboard/user-creation.js';

function fixture(request = async () => ({ email: 'ada@example.com' })) {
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
    const fields = ['fullName', 'email', 'password', 'confirmation', 'group'].map(key => node(`create-user-${key}`));
    const root = { querySelector: selector => node(selector.slice(1)), querySelectorAll: () => fields };
    let refreshes = 0;
    const api = { request, session: async () => {} };
    const creation = new UserCreation(root, api, async () => { refreshes++; });
    for (const [key, value] of Object.entries({ fullName: 'Ada Lovelace', email: 'ada@example.com', password: 'a-long-test-password', confirmation: 'a-long-test-password', group: 'editor' })) node(`create-user-${key}`).value = value;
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
    app.creation.close();
    assert.equal(app.node('create-user-dialog').open, true);
    await app.creation.save();
    assert.equal(calls.length, 1);
    assert.deepEqual(calls[0], ['/api/v1/admin/users', { fullName: 'Ada Lovelace', email: 'ada@example.com', password: 'a-long-test-password', group: 'editor' }]);
    resolve({ email: 'ada@example.com' });
    await saving;
    assert.equal(app.node('create-user-dialog').open, false);
    assert.equal(app.node('create-user-password').value, '');
    assert.equal(app.node('users-success').hidden, false);
    assert.equal(app.node('create-user-loading').hidden, true);
    assert.equal(app.refreshes(), 1);
});

test('errors retain inputs, mark the field and retry the latest corrected values', async () => {
    const app = fixture(async () => { throw Object.assign(new Error('E-Mail bereits vergeben'), { code: 'email_exists', status: 409 }); });
    app.creation.open();
    await app.creation.save();
    assert.equal(app.node('create-user-error').hidden, false);
    assert.equal(app.node('create-user-email')['aria-invalid'], 'true');
    assert.equal(app.node('create-user-password').value, 'a-long-test-password');
    assert.equal(app.node('create-user-error').focused, true);
    app.node('create-user-email').value = 'new@example.com';
    app.api.request = async (path, payload) => { assert.equal(payload.email, 'new@example.com'); return { email: payload.email }; };
    await app.node('create-user-retry').handlers.click();
    assert.equal(app.node('users-success').hidden, false);
});

test('password confirmation and UTF-8 byte limits are checked before sending', async () => {
    let calls = 0;
    const app = fixture(async () => { calls++; });
    app.node('create-user-confirmation').value = 'different';
    await app.creation.save();
    assert.equal(calls, 0);
    app.node('create-user-password').value = app.node('create-user-confirmation').value = '😀'.repeat(20);
    await app.creation.save();
    assert.equal(calls, 0);
    assert.match(app.node('create-user-password').validationMessage, /72/);
});

test('revoked access clears secrets and ignores late responses', async () => {
    let resolve;
    const app = fixture(() => new Promise(done => { resolve = done; }));
    app.creation.open();
    const saving = app.creation.save();
    app.creation.setAccess(false);
    assert.equal(app.node('create-user-dialog').open, false);
    assert.equal(app.node('create-user-password').value, '');
    resolve({ email: 'ada@example.com' });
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
