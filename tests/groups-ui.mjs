import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { dialogs } from '../public/assets/js/dashboard/action-dialog.js';
import { UserManagement } from '../public/assets/js/dashboard/users.js';
import { loading } from '../public/assets/js/dashboard/loading-notice.js';
loading.delay = 0;

import { userRow } from '../public/assets/js/dashboard/user-row.js';
const authViewSource = await readFile(new URL('../public/assets/js/auth/view.js', import.meta.url), 'utf8');
const { AuthView } = await import(`data:text/javascript;base64,${Buffer.from(authViewSource).toString('base64')}`);
const groups = [{ value: 'administrator', label: 'Administrator', description: 'Voller Zugriff.' },
    { value: 'editor', label: 'Redakteur', description: 'Blog.' }, { value: 'moderator', label: 'Moderator', description: 'Nur Kommentare.' }];

function element(tag = '') {
    return { tag, dataset: {}, children: [], hidden: true, disabled: false,
        append(...children) { this.children.push(...children); }, add(option) { this.children.push(option); },
        replaceChildren(...children) { this.children = children; }, setAttribute(name, value) { this[name] = value; },
        addEventListener() {}, focus() { this.focused = true; },
        reportValidity() { return true; }, remove() { this.removed = true; },
        querySelector(selector) { return this.children.find(child => child.tag === selector)
            ?? this.children.map(child => child.querySelector?.(selector)).find(Boolean); } };
}
function setupDom() {
    globalThis.document = { createElement: element };
    globalThis.Option = class { constructor(label, value) { this.textContent = label; this.value = value; this.dataset = {}; } };
}
function fixture(api, onChange = async () => {}) {
    const nodes = Object.fromEntries(['users-retry', 'users-previous', 'users-next', 'users-list', 'users-error',
        'users-success', 'users-loading', 'users-empty', 'users-pagination', 'users-page', 'users-error-message'].map(id => [id, element()]));
    const root = { querySelector: selector => nodes[selector.slice(1)], querySelectorAll: () => Object.values(nodes), setAttribute() {} };
    return { manager: new UserManagement(root, api, onChange), nodes };
}

test('the group hint follows the selected group', async () => {
    const { groupHint } = await import('../public/assets/js/dashboard/group-hint.js');
    const options = [{ dataset: { description: 'Blog.' } }, { dataset: { description: 'Nur Kommentare.' } }];
    let selected = 0; let listener;
    const select = { get selectedOptions() { return [options[selected]]; }, addEventListener(name, callback) { listener = callback; } };
    const hint = { textContent: '' };
    groupHint(select, hint);
    assert.equal(hint.textContent, 'Blog.');
    selected = 1; listener();
    assert.equal(hint.textContent, 'Nur Kommentare.');
});

test('the overview explains every group from the server definitions', async () => {
    const help = await readFile(new URL('../templates/dashboard/group-help.php', import.meta.url), 'utf8');
    assert.match(help, /<details class="group-help">/);
    assert.match(help, /UserGroup::options\(\)/);
    assert.match(await readFile(new URL('../templates/dashboard/panels.php', import.meta.url), 'utf8'), /group-help\.php/);
    assert.match(await readFile(new URL('../templates/dashboard/user-creation.php', import.meta.url), 'utf8'), /create-user-group-hint/);
});

test('row uses literal account text, linked labels and the selected group', () => {
    setupDom();
    const row = userRow({ id: 2, username: '<img onerror=alert(1)>', group: 'moderator' }, groups);
    assert.equal(row.children[0].textContent, '<img onerror=alert(1)>');
    assert.equal(row.children[1].children[0].htmlFor, row.querySelector('input').id);
    assert.equal(row.querySelector('input').required, true);
    assert.equal(row.querySelector('select').value, 'moderator');
    assert.deepEqual(row.querySelector('select').children.map(option => option.dataset.description), ['Voller Zugriff.', 'Blog.', 'Nur Kommentare.']);
    assert.equal(row.querySelector('select')['aria-describedby'], 'group-2-hint');
    assert.deepEqual(row.querySelector('select').children.map(option => option.textContent), ['Administrator', 'Redakteur', 'Moderator']);
});

test('list exposes loading, error/retry, empty and success states', async () => {
    setupDom();
    let complete;
    const app = fixture({ request: () => new Promise(resolve => { complete = resolve; }) });
    const pending = app.manager.load();
    assert.equal(app.nodes['users-loading'].hidden, false);
    assert.equal(app.manager.busy, true);
    complete({ users: [], groups, page: 1, pages: 1 });
    await pending;
    assert.equal(app.nodes['users-empty'].hidden, false);
    assert.equal(app.nodes['users-loading'].hidden, true);
    app.manager.api.request = async () => { throw new Error('Verbindung fehlgeschlagen'); };
    await app.manager.load();
    assert.equal(app.nodes['users-error'].hidden, false);
    assert.equal(app.nodes['users-retry'].focused, true);
    app.manager.api.request = async () => ({ users: [{ id: 1, username: 'admin', group: 'administrator' }], groups, page: 1, pages: 2 });
    await app.manager.retry();
    assert.equal(app.nodes['users-error'].hidden, true);
    assert.equal(app.nodes['users-empty'].hidden, true);
    assert.equal(app.nodes['users-list'].children.length, 1);
    assert.equal(app.nodes['users-next'].disabled, false);
});

test('row groups actions and keeps deletion distinct from saving', () => {
    setupDom();
    const row = userRow({ id: 2, username: 'user', group: 'editor' }, groups);
    const actions = row.children.at(-1);
    assert.equal(actions.className, 'user-actions');
    assert.deepEqual(actions.children.map(button => button.type), ['submit', 'button', 'button', 'button']);
    assert.equal(actions.children[3].dataset.action, 'tokens');
    assert.equal(actions.children[1].dataset.action, 'password');
    assert.equal(actions.children[1]['aria-controls'], 'password-dialog');
    assert.equal(actions.children[2].dataset.action, 'delete');
    assert.equal(actions.children[2].className, 'button button-delete');
    assert.equal(row['aria-label'], 'Benutzer user bearbeiten');
});

test('save sends the explicit group, confirms success and refreshes permissions', async () => {
    setupDom();
    let request;
    let refreshes = 0;
    const app = fixture({ request: async (...args) => { request = args; return {}; } }, async () => { refreshes++; });
    await app.manager.save(userRow({ id: 3, fullName: 'Grace Hopper', username: 'moderator', group: 'moderator' }, groups));
    assert.deepEqual(request, ['/api/v1/admin/users/3', { fullName: 'Grace Hopper', group: 'moderator' }]);
    assert.equal(app.nodes['users-success'].hidden, false);
    assert.equal(refreshes, 1);
});

test('delete requires confirmation and preserves the row when the request fails', async () => {
    setupDom();
    let calls = 0;
    const app = fixture({ request: async () => { calls++; throw new Error('Löschen fehlgeschlagen'); } });
    const row = userRow({ id: 3, username: 'user', group: 'editor' }, groups);
    dialogs.confirm = () => false;
    await app.manager.delete(row);
    assert.equal(calls, 0);
    dialogs.confirm = () => true;
    await app.manager.delete(row);
    assert.equal(calls, 1);
    assert.equal(row.removed, undefined);
    assert.equal(app.nodes['users-error'].hidden, false);
    dialogs.confirm = () => false;
    await app.manager.retry();
    assert.equal(calls, 1);
});

test('confirmed deletion refreshes accounts and announces success', async () => {
    setupDom();
    const calls = [];
    const app = fixture({ request: async (...args) => {
        calls.push(args);
        return { users: [], groups, page: 1, pages: 1 };
    } });
    dialogs.confirm = () => true;
    const row = userRow({ id: 3, username: 'user', group: 'editor' }, groups);
    await app.manager.delete(row);
    assert.deepEqual(calls[0], ['/api/v1/admin/users/3/delete', {}]);
    assert.equal(row.removed, true);
    assert.equal(app.nodes['users-success'].hidden, false);
});

test('full name is required only in registration mode, including AJAX navigation', () => {
    setupDom();
    const nodes = {};
    const root = { querySelector(selector) { return nodes[selector] ??= element(); } };
    const view = new AuthView(root);
    view.form.reset = () => {};
    view.form.querySelectorAll = () => [];
    view.get('submit-button').firstChild = {};
    view.configureForm(false, '');
    assert.equal(view.get('full-name-field').hidden, false);
    assert.equal(view.get('full-name').required, true);
    assert.equal(view.get('full-name').disabled, false);
    view.get('password').type = 'text';
    view.configureForm(true, '');
    assert.equal(view.get('password').type, 'password');
    assert.equal(root.querySelector('.password-toggle')['aria-pressed'], 'false');
    assert.equal(root.querySelector('.password-toggle')['aria-label'], 'Passwort anzeigen');
    assert.equal(view.get('full-name-field').hidden, true);
    assert.equal(view.get('full-name').required, false);
    assert.equal(view.get('full-name').disabled, true);
});
