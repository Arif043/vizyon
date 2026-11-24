import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const { GeneralSettings } = await import('../public/assets/js/dashboard/general.js');
const apiSource = await readFile(new URL('../public/assets/js/auth/api.js', import.meta.url), 'utf8');
const { AuthApi } = await import(`data:text/javascript;base64,${Buffer.from(apiSource).toString('base64')}`);

function fixture(api) {
    const nodes = {};
    const root = { setAttribute() {}, querySelector(selector) {
        return nodes[selector.slice(1)] ??= { hidden: true, value: '', files: [], checked: false,
            events: {}, addEventListener(name, handler) { this.events[name] = handler; },
            showModal() { this.open = true; }, close() { this.open = false; this.events.close?.(); },
            focus() { this.focused = true; }, reportValidity() { return true; },
            setAttribute(name, value) { this[name] = value; },
            removeAttribute(name) { delete this[name]; }, dispatchEvent(event) { this.events[event.type]?.(event); } };
    } };
    const general = new GeneralSettings(root, api);
    return { general, nodes };
}

test('settings expose loading, error/retry, empty favicon and loaded form', async () => {
    let complete;
    const { general, nodes } = fixture({ request: () => new Promise(resolve => { complete = resolve; }) });
    general.setAccess(true);
    const pending = general.load();
    assert.equal(nodes['general-loading'].hidden, false);
    assert.equal(nodes['general-fields'].disabled, true);
    complete({ defaultTitle: '', favicon: null });
    await pending;
    assert.equal(nodes['general-empty'].hidden, false);
    assert.equal(nodes['general-form'].hidden, false);
    general.api.request = async () => { throw new Error('Verbindung fehlgeschlagen'); };
    await general.load(true);
    assert.equal(nodes['general-error'].hidden, false);
    assert.equal(nodes['general-retry'].focused, true);
    general.api.request = async () => ({ defaultTitle: 'Website', favicon: { faviconUrl: '/media/icon' } });
    await general.retry();
    assert.equal(nodes['general-error'].hidden, true);
    assert.equal(nodes['favicon-image'].src, '/media/icon');
    assert.equal(nodes['general-empty'].hidden, true);
});

test('save sends a native multipart body and preserves inputs on failure', async () => {
    let submitted;
    const { general, nodes } = fixture({ request: async (path, payload) => {
        submitted = [path, payload];
        throw new Error('Speichern fehlgeschlagen');
    } });
    general.setAccess(true);
    general.render({ defaultTitle: 'Mein Titel', favicon: null });
    await general.save();
    assert.equal(submitted[0], '/api/v1/admin/general');
    assert.equal(submitted[1].get('defaultTitle'), 'Mein Titel');
    assert.equal(nodes['default-title'].value, 'Mein Titel');
    general.api.request = async () => ({ defaultTitle: 'Mein Titel', favicon: null });
    await general.retry();
    assert.equal(nodes['general-success'].hidden, false);
    assert.equal(nodes['general-loading'].hidden, true);
});

test('compact website row opens a lazy dialog, preserves drafts and returns focus on close', async () => {
    let requests = 0;
    const { general, nodes } = fixture({ request: async () => { requests++; return { defaultTitle: 'Website', favicon: null }; } });
    assert.equal(requests, 0);
    await general.open();
    assert.equal(nodes['general-dialog'].open, true);
    assert.equal(nodes['general-dialog-title'].focused, true);
    nodes['default-title'].value = 'Ungespeicherter Titel';
    general.close();
    assert.equal(nodes['general-dialog'].open, false);
    assert.equal(nodes['general-open'].focused, true);
    await general.open();
    assert.equal(requests, 1);
    assert.equal(nodes['default-title'].value, 'Ungespeicherter Titel');
});

test('saving blocks closing and Escape, with duplicate submissions prevented', async () => {
    let finish, saves = 0;
    const { general, nodes } = fixture({ request: () => { saves++; return new Promise(resolve => { finish = resolve; }); } });
    general.setAccess(true);
    general.render({ defaultTitle: 'Website', favicon: null });
    nodes['general-dialog'].showModal();
    const pending = general.save();
    assert.equal(nodes['general-close'].disabled, true);
    general.close();
    let prevented = false;
    nodes['general-dialog'].events.cancel({ preventDefault() { prevented = true; } });
    assert.equal(prevented, true);
    assert.equal(nodes['general-dialog'].open, true);
    await general.save(); assert.equal(saves, 1);
    finish({ defaultTitle: 'Website', favicon: null }); await pending;
    assert.equal(nodes['general-close'].disabled, false);
    general.close(); assert.equal(nodes['general-dialog'].open, false);
});

test('title and favicon controls belong to the compact row dialog, alongside SEO-style sections', async () => {
    const template = await readFile(new URL('../templates/dashboard/general.php', import.meta.url), 'utf8');
    assert.match(template, /class="general-seo general-basics"/);
    assert.match(template, /id="general-open"[^>]*aria-controls="general-dialog"/);
    const dialog = template.slice(template.indexOf('<dialog id="general-dialog"'), template.indexOf('</dialog>'));
    assert.match(dialog, /id="general-form"/);
    assert.match(dialog, /id="default-title"/);
    assert.match(dialog, /id="website-favicon"/);
});

test('readonly roles cannot send settings mutations and drafts survive tab visits', async () => {
    let calls = 0;
    const { general, nodes } = fixture({ request: async () => { calls++; return { defaultTitle: 'Gespeichert', favicon: null }; } });
    general.setAccess(false);
    await general.load();
    await general.save();
    assert.equal(calls, 1);
    assert.equal(nodes['general-fields'].disabled, true);
    nodes['default-title'].value = 'Entwurf';
    await general.load();
    assert.equal(nodes['default-title'].value, 'Entwurf');
});

test('multipart API keeps browser boundaries while retaining CSRF and cookies', () => {
    const api = new AuthApi('');
    api.csrfToken = 'test-csrf';
    const payload = new FormData();
    payload.set('defaultTitle', 'Test');
    const options = api.options(payload, {}, new AbortController().signal);
    assert.equal(options.headers['Content-Type'], undefined);
    assert.equal(options.headers['X-CSRF-Token'], 'test-csrf');
    assert.equal(options.credentials, 'same-origin');
    assert.equal(options.body, payload);
    assert.equal(api.options({ username: 'test' }, {}).headers['Content-Type'], 'application/json');
});

test('favicon preview has its own loading, failure/retry and success states', () => {
    const { general, nodes } = fixture({});
    general.render({ defaultTitle: 'Website', favicon: { faviconUrl: '/media/icon' } });
    assert.equal(nodes['favicon-preview-loading'].hidden, false);
    general.previewState('error');
    assert.equal(nodes['favicon-preview-error'].hidden, false);
    assert.equal(nodes['favicon-preview-retry'].hidden, false);
    general.previewState('ready');
    assert.equal(nodes['favicon-image'].hidden, false);
    assert.equal(nodes['favicon-preview-error'].hidden, true);
});

test('favicon edits use the full-size generated PNG, not the small browser preview', () => {
    const { general } = fixture({});
    general.render({ defaultTitle: 'Website', favicon: { faviconUrl: '/media/id/icon', url: '/media/id/file', faviconSet: true } });
    assert.equal(general.imageUpload.source(), '/media/id/file');
});

test('favicon validation names and focuses the upload field while preserving inputs', async () => {
    const { general, nodes } = fixture({});
    general.get('default-title').value = 'Nicht verlieren';
    await general.error({ code: 'invalid_favicon', message: 'Quadratisches Bild erforderlich.', fields: { favicon: 'Mindestens 512 × 512 Pixel.' } });
    assert.equal(nodes['favicon-error'].hidden, false);
    assert.equal(nodes['favicon-error'].textContent, 'Mindestens 512 × 512 Pixel.');
    assert.equal(nodes['website-favicon']['aria-invalid'], 'true');
    assert.equal(nodes['website-favicon'].focused, true);
    assert.equal(nodes['default-title'].value, 'Nicht verlieren');
    general.faviconError('');
    assert.equal(nodes['favicon-error'].hidden, true);
    assert.equal(nodes['website-favicon']['aria-invalid'], undefined);
});

test('favicon picker and removal speak of the favicon, not a generic file', () => {
    const { general, nodes } = fixture({});
    general.setAccess(true);
    assert.equal(nodes['favicon-picker-label'].textContent, 'Favicon auswählen');
    assert.equal(nodes['favicon-remove'].hidden, true);
    general.render({ defaultTitle: 'Website', favicon: { faviconUrl: '/media/icon', url: '/media/icon-source' } });
    general.setAccess(true);
    assert.equal(nodes['favicon-picker-label'].textContent, 'Favicon ersetzen');
    assert.equal(nodes['favicon-remove'].hidden, false);
    assert.equal(nodes['favicon-remove'].textContent, 'Favicon entfernen');
    nodes['favicon-remove'].events.click();
    assert.equal(nodes['remove-favicon'].checked, true);
    assert.equal(nodes['favicon-remove'].textContent, 'Entfernen rückgängig');
    assert.match(nodes['favicon-selected'].textContent, /Das gespeicherte Favicon wird beim Speichern entfernt/);
});
