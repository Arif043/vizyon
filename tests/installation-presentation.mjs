import { test } from 'node:test';
import assert from 'node:assert/strict';
import { InstallationPresentation } from '../public/assets/js/auth/presentation.js';

const values = { language: 'de-DE', timezone: 'Europe/Berlin', dateFormat: 'iso', timeFormat: '24h' };
const choices = Object.fromEntries(Object.entries(values).map(([field, value]) => [field, { [value]: value }]));
const tick = () => new Promise(resolve => setImmediate(resolve));

function fixture(request = async path => path.includes('options') ? choices : { presentation: {} }) {
    const nodes = new Map(), calls = [], redirects = []; let completed = 0;
    const node = selector => {
        if (!nodes.has(selector)) nodes.set(selector, {
            hidden: true, disabled: false, value: '', children: [], attributes: {}, events: {},
            addEventListener(name, handler) { this.events[name] = handler; },
            setAttribute(name, value) { this.attributes[name] = value; },
            removeAttribute(name) { delete this.attributes[name]; },
            replaceChildren(...children) { this.children = children; }, append(child) { this.children.push(child); },
            focus() { this.focused = true; }, reportValidity: () => true,
        });
        return nodes.get(selector);
    };
    globalThis.document = { createElement: () => ({}) };
    globalThis.window = { location: { replace: path => redirects.push(path) } };
    const root = { dataset: {}, querySelector: node };
    const api = { basePath: '/cms', request: async (path, payload) => { calls.push({ path, payload }); return request(path, payload); }, session: async () => {} };
    const ui = new InstallationPresentation(root, api, () => completed++);
    const get = name => node(`#setup-${name}`);
    return { ui, root, api, get, calls, redirects, completed: () => completed,
        fill() { for (const [field, value] of Object.entries(values)) get(field).value = value; } };
}

test('second slide uses server choices, explicit progress, required empty selections and focus', async () => {
    const app = fixture(); await app.ui.open();
    assert.equal(app.root.dataset.setupStep, 'presentation');
    assert.equal(app.root.querySelector('#auth-form').hidden, true);
    assert.equal(app.get('step-presentation').attributes['aria-current'], 'step');
    assert.equal(app.root.querySelector('#page-title').focused, true);
    assert.equal(app.get('form').hidden, false);
    for (const field of Object.keys(values)) {
        assert.equal(app.get(field).value, '');
        assert.equal(app.get(field).children[1].value, values[field]);
    }
});

test('saving is asynchronous, prevents duplicates and completes only after all settings are saved', async () => {
    const app = fixture(); await app.ui.open(); app.fill();
    let finish; app.api.request = (path, payload) => { app.calls.push({ path, payload }); return new Promise(resolve => { finish = resolve; }); };
    const pending = app.ui.save();
    assert.equal(app.get('loading').hidden, false);
    assert.equal(app.get('fields').disabled, true);
    await app.ui.save();
    assert.equal(app.completed(), 0);
    assert.deepEqual(app.calls.at(-1).payload, { ...values, languages: ['de-DE'] });
    finish({ presentation: values }); await pending;
    assert.equal(app.completed(), 1);
    assert.equal(app.get('success').hidden, false);
    assert.equal(app.calls.filter(call => call.path.includes('initialize')).length, 1);
});

test('save errors retain values, show field errors and retry only presentation, never registration', async () => {
    const app = fixture(); await app.ui.open(); app.fill();
    app.api.request = async () => { throw Object.assign(new Error('Zeitzone prüfen.'), { fields: { timezone: 'Ungültige Zeitzone.' } }); };
    await app.ui.save();
    assert.equal(app.completed(), 0);
    assert.equal(app.get('timezone').value, 'Europe/Berlin');
    assert.equal(app.get('timezone').attributes['aria-invalid'], 'true');
    assert.equal(app.get('timezone-error').textContent, 'Ungültige Zeitzone.');
    assert.equal(app.get('error').focused, true);
    app.api.request = async path => { assert.match(path, /general\/initialize$/); return {}; };
    app.get('retry').events.click(); await tick();
    assert.equal(app.completed(), 1);
});

test('missing choices expose an empty state with reload, transport errors expose retry', async () => {
    const app = fixture(async () => ({})); await app.ui.open();
    assert.equal(app.get('empty').hidden, false);
    assert.equal(app.get('form').hidden, true);
    app.api.request = async () => { throw new Error('Nicht erreichbar.'); };
    app.get('reload').events.click(); await tick();
    assert.equal(app.get('error').hidden, false);
    assert.equal(app.get('error-message').textContent, 'Nicht erreichbar.');
});

test('page leave invalidates pending saves and expired sessions offer login without losing the account', async () => {
    const app = fixture(); await app.ui.open(); app.fill();
    app.api.request = async () => { throw Object.assign(new Error('Expired'), { status: 401 }); };
    await app.ui.save(); app.get('retry').events.click();
    assert.deepEqual(app.redirects, ['/cms/admin/login']);
    let finish; app.api.request = () => new Promise(resolve => { finish = resolve; });
    const pending = app.ui.save(); app.ui.dispose(); finish({}); await pending;
    assert.equal(app.completed(), 0);
});
