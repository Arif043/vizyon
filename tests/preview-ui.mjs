import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { previewBody, PreviewAction } from '../public/assets/js/dashboard/preview.js';
import { WebsitePopups } from '../public/assets/js/popups/public.js';

const node = () => {
    const listeners = {}; const attributes = {};
    return { hidden: false, disabled: false, textContent: '', attributes, classList: { toggle(name, on) { attributes.class = on ? name : ''; } },
        setAttribute(name, value) { attributes[name] = String(value); }, removeAttribute(name) { delete attributes[name]; },
        getAttribute(name) { return attributes[name] ?? null; },
        addEventListener(type, callback) { (listeners[type] ??= []).push(callback); }, click() { return Promise.all((listeners.click ?? []).map(callback => callback())); } };
};
function setup({ request, payload = () => ({ title: 'Neu' }), blocked = false } = {}) {
    const button = node(), status = node(), save = node();
    const tab = { opener: 'admin', closed: false, location: { href: 'about:blank' }, document: { title: '', body: { textContent: '' } }, close() { this.closed = true; } };
    const opened = [];
    globalThis.window = { open: (...args) => { opened.push(args); return blocked ? null : tab; } };
    const calls = [];
    const api = { request: async (...args) => { calls.push(args); return request ? request(...args) : { url: '/admin/preview/' + 'a'.repeat(32) }; } };
    const action = new PreviewAction(button, status, { api, target: () => ({ kind: 'page', key: 'home', locale: 'de-DE' }), payload }, save);
    return { action, button, status, save, tab, opened, calls };
}

test('files of a save payload become blob URLs; JSON payloads pass unchanged', () => {
    let created = 0; globalThis.URL.createObjectURL = () => `blob:http://localhost/${String(++created).padStart(8, '0')}-0000-4000-8000-000000000000`;
    const file = new File(['x'], 'garten.png', { type: 'image/png' }); const form = new FormData();
    form.append('payload', JSON.stringify({ elements: { image: { upload: 'f0' } } })); form.append('f0', file);
    const body = previewBody({ kind: 'section' }, form);
    assert.deepEqual(body.payload, { elements: { image: { upload: 'f0' } } });
    assert.match(body.uploads.f0, /^blob:http:\/\/localhost\//);
    const again = new FormData(); again.append('payload', '{}'); again.append('f0', file);
    assert.equal(previewBody({}, again).uploads.f0, body.uploads.f0, 'the same file keeps one object URL');
    assert.deepEqual(previewBody({ kind: 'page' }, { title: 'x' }), { target: { kind: 'page' }, payload: { title: 'x' } });
});

test('the preview button mirrors the save button', () => {
    const { button } = setup();
    assert.equal(button.hidden, false);
    const mirror = new PreviewAction(node(), node(), {}, Object.assign(node(), { hidden: true, disabled: true }));
    assert.equal(mirror.button.hidden, true); assert.equal(mirror.button.disabled, true);
});

test('success opens one reused, detached tab with the private preview URL', async () => {
    const { button, status, tab, opened, calls } = setup();
    await button.click();
    assert.deepEqual(opened[0], ['', 'vizyon-preview']);
    assert.equal(tab.opener, null, 'website scripts in the preview cannot reach the admin window');
    assert.equal(calls[0][0], '/api/v1/admin/preview');
    assert.deepEqual(calls[0][1], { target: { kind: 'page', key: 'home', locale: 'de-DE' }, payload: { title: 'Neu' } });
    assert.equal(tab.location.href, '/admin/preview/' + 'a'.repeat(32));
    assert.equal(status.hidden, false); assert.equal(status.getAttribute('role'), 'status');
    assert.match(status.textContent, /Vorschau im Tab „Vorschau“ geöffnet/);
    assert.equal(button.getAttribute('aria-busy'), null);
});

test('failures close the blank tab, explain the fields and keep the button for a retry', async () => {
    const error = Object.assign(new Error('Bitte die markierten Felder korrigieren.'), { fields: { 'elements.headline': 'Maximal 160 Zeichen.' } });
    const { button, status, tab } = setup({ request: () => { throw error; } });
    await button.click();
    assert.equal(tab.closed, true);
    assert.equal(status.getAttribute('role'), 'alert');
    assert.equal(status.textContent, 'Bitte die markierten Felder korrigieren. Maximal 160 Zeichen. Nichts wurde gespeichert.');
    assert.equal(button.hidden, false); assert.equal(button.disabled, false);
});

test('blocked pop-ups and local payload errors are reported without a request', async () => {
    const blocked = setup({ blocked: true });
    await blocked.button.click();
    assert.match(blocked.status.textContent, /Pop-ups für die Verwaltung erlauben/); assert.equal(blocked.calls.length, 0);
    const invalid = setup({ payload: () => { throw new Error('Bitte zu jeder Mobile-Variante auch eine Desktop-Datei auswählen.'); } });
    await invalid.button.click();
    assert.equal(invalid.opened.length, 0); assert.equal(invalid.calls.length, 0);
    assert.match(invalid.status.textContent, /Mobile-Variante/);
});

test('website popups show an embedded preview without calling the delivery endpoint', async () => {
    const parts = {}; const part = name => (parts[name] ??= { ...node(), replaceChildren() {}, querySelectorAll: () => [], showModal() { this.open = true; }, close() { this.open = false; }, focus() {}, append() {} });
    const root = { dataset: { endpoint: '/api/v1/popups', basePath: '', preview: JSON.stringify({ id: 'preview', label: 'Hinweis', elements: {}, definitions: {}, media: [], delay: 0, endsAt: null }) },
        querySelector: selector => selector === '#website-popup-title' ? part('title') : part(/data-popup-([a-z]+)/.exec(selector)[1]), setAttribute() {} };
    globalThis.document = { hidden: false, addEventListener() {}, removeEventListener() {}, querySelector: () => null, activeElement: null };
    globalThis.window = { addEventListener() {} };
    let fetched = false; globalThis.fetch = async () => { fetched = true; throw new Error('no'); };
    const popups = new WebsitePopups(root);
    await popups.load();
    assert.equal(fetched, false);
    assert.equal(parts.title.textContent, 'Hinweis');
    await new Promise(resolve => setTimeout(resolve, 5));
    assert.equal(parts.dialog.open, true, 'a preview opens without the campaign delay');
    popups.destroy();
});

test('every editor offers a linked preview button next to its save action', async () => {
    const files = await Promise.all(['content', 'blog', 'campaigns', 'general-content'].map(name => readFile(new URL(`../templates/dashboard/${name}.php`, import.meta.url), 'utf8')));
    const html = files.join('\n');
    for (const id of ['content-title', 'content-seo', 'content-element', 'content-blog', 'campaign', 'general-content']) {
        assert.match(html, new RegExp(`<button id="${id}-preview" type="button" class="button button-secondary" aria-describedby="${id}-preview-status" hidden>Vorschau</button>`), id);
        assert.match(html, new RegExp(`<p id="${id}-preview-status" class="general-hint preview-status" role="status" hidden></p>`), id);
    }
    assert.doesNotMatch(html, /style="/);
});
