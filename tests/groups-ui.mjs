import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const rowSource = await readFile(new URL('../public/assets/js/dashboard/user-row.js', import.meta.url), 'utf8');
const rowUrl = `data:text/javascript;base64,${Buffer.from(rowSource).toString('base64')}`;
const { userRow } = await import(rowUrl);
const managerSource = (await readFile(new URL('../public/assets/js/dashboard/users.js', import.meta.url), 'utf8'))
    .replace("'./user-row.js'", JSON.stringify(rowUrl));
const { UserManagement } = await import(`data:text/javascript;base64,${Buffer.from(managerSource).toString('base64')}`);
const groups = [{ value: 'administrator', label: 'Administrator' }, { value: 'editor', label: 'Redakteur' }, { value: 'moderator', label: 'Moderator' }];

function element(tag = '') {
    return { tag, dataset: {}, children: [], hidden: true, disabled: false,
        append(...children) { this.children.push(...children); }, add(option) { this.children.push(option); },
        replaceChildren(...children) { this.children = children; }, setAttribute(name, value) { this[name] = value; },
        addEventListener() {}, focus() { this.focused = true; },
        querySelector(selector) { return this.children.find(child => child.tag === selector); } };
}
function setupDom() {
    globalThis.document = { createElement: element };
    globalThis.Option = class { constructor(label, value) { this.textContent = label; this.value = value; } };
}
function fixture(api, onChange = async () => {}) {
    const nodes = Object.fromEntries(['users-retry', 'users-previous', 'users-next', 'users-list', 'users-error',
        'users-success', 'users-loading', 'users-empty', 'users-pagination', 'users-page', 'users-error-message'].map(id => [id, element()]));
    const root = { querySelector: selector => nodes[selector.slice(1)], querySelectorAll: () => Object.values(nodes), setAttribute() {} };
    return { manager: new UserManagement(root, api, onChange), nodes };
}

test('row uses literal account text, linked labels and the selected group', () => {
    setupDom();
    const row = userRow({ id: 2, email: '<img onerror=alert(1)>', group: 'moderator' }, groups);
    assert.equal(row.children[0].textContent, '<img onerror=alert(1)>');
    assert.equal(row.children[0].htmlFor, row.children[1].id);
    assert.equal(row.children[1].value, 'moderator');
    assert.deepEqual(row.children[1].children.map(option => option.textContent), ['Administrator', 'Redakteur', 'Moderator']);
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
    app.manager.api.request = async () => ({ users: [{ id: 1, email: 'admin@example.com', group: 'administrator' }], groups, page: 1, pages: 2 });
    await app.manager.retry();
    assert.equal(app.nodes['users-error'].hidden, true);
    assert.equal(app.nodes['users-empty'].hidden, true);
    assert.equal(app.nodes['users-list'].children.length, 1);
    assert.equal(app.nodes['users-next'].disabled, false);
});

test('save sends the explicit group, confirms success and refreshes permissions', async () => {
    setupDom();
    let request;
    let refreshes = 0;
    const app = fixture({ request: async (...args) => { request = args; return {}; } }, async () => { refreshes++; });
    await app.manager.save(userRow({ id: 3, email: 'moderator@example.com', group: 'moderator' }, groups));
    assert.deepEqual(request, ['/api/v1/admin/users/3/group', { group: 'moderator' }]);
    assert.equal(app.nodes['users-success'].hidden, false);
    assert.equal(refreshes, 1);
});
