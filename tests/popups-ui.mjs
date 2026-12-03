import { dialogs } from '../public/assets/js/dashboard/action-dialog.js';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fixture } from './Feature/Content/ui-fixture.mjs';
import { Campaigns } from '../public/assets/js/dashboard/campaigns.js';
import { WebsitePopups } from '../public/assets/js/popups/public.js';

const id = 'a'.repeat(32);
const overview = () => ({ locale: 'de-DE', canEdit: true, schemaHash: 'hash', pages: { home: { label: 'Home' } },
    templates: { notice: { label: 'Hinweis', elements: { heading: { type: 'text', label: 'Überschrift', order: 0 } }, defaults: { heading: null } } }, campaigns: [] });
const detail = () => ({ ...overview(), campaign: { id, version: 2, template: 'notice', name: 'Campaign', elements: { heading: 'Saved heading' }, pageKeys: [], startsAt: null, endsAt: null, priority: 0, delay: 0, status: 'draft', published: false }, media: [] });
function setup(request) {
    const state = fixture(request); globalThis.Option = function (label, value) { const option = document.createElement('option'); option.textContent = label; option.value = value; return option; };
    const ui = new Campaigns(state.root, state.api, locale => { state.api.contentLocale = locale; });
    Object.defineProperty(ui.get('pageKeys'), 'options', { get() { return this.children; } });
    Object.defineProperty(ui.get('pageKeys'), 'selectedOptions', { get() { return this.children.filter(item => item.selected); } });
    ui.get('form').reportValidity = () => true;
    return { ...state, ui };
}
test('campaigns expose loading, empty, config CTA, failure/retry and safely rendered summaries', async () => {
    let complete; const { ui, api } = setup(() => new Promise(resolve => { complete = resolve; }));
    const loading = ui.load('#popups'); assert.equal(ui.get('loading').hidden, false); complete(overview()); await loading;
    assert.equal(ui.get('empty').hidden, false); assert.equal(ui.get('new').hidden, false);
    api.request = async () => { throw new Error('Offline'); }; await ui.load('#popups'); assert.equal(ui.get('error').hidden, false); assert.equal(ui.get('retry').hidden, false);
    api.request = async () => ({ ...overview(), templates: {} }); await ui.retry(); assert.equal(ui.get('unconfigured').hidden, false); assert.equal(ui.get('new').hidden, true);
    api.request = async () => ({ ...overview(), campaigns: [{ ...detail().campaign, name: '<literal>' }] }); await ui.load('#popups');
    assert.equal(ui.get('list').children[0].children[0].textContent, '<literal>');
});
test('campaign writes use versioned multipart AJAX, block duplicates and retain failed edits', async () => {
    const { ui, api } = setup(async () => detail()); await ui.load('#popups/' + id); ui.changed();
    ui.get('name').value = 'Updated'; let complete; let calls = 0;
    api.request = async (url, form) => { calls++; const input = JSON.parse(form.get('payload')); assert.equal(input.version, 2); assert.equal(input.name, 'Updated'); assert.equal(input.elements.heading, 'Saved heading'); return new Promise(resolve => { complete = resolve; }); };
    const saving = ui.save(); await ui.save(); assert.equal(calls, 1); assert.equal(await ui.allowLeave(), false); assert.equal(ui.get('settings').disabled, true);
    complete(detail()); await saving; assert.equal(ui.dirty, false); assert.equal(ui.get('success').hidden, false);
    ui.get('name').value = 'Retained'; ui.changed(); api.request = async () => { throw Object.assign(new Error('Conflict'), { status: 409 }); };
    await ui.save(); assert.equal(ui.get('name').value, 'Retained'); assert.equal(ui.dirty, true); assert.equal(ui.get('reload').hidden, false);
});
test('switching campaigns keeps the editor visible and preserves the sidebar links', async () => {
    const first = detail().campaign;
    const next = { ...first, id: 'b'.repeat(32), name: 'Next campaign' };
    const list = { ...overview(), campaigns: [first, next] };
    const { ui, api } = setup(async url => url.includes(id) ? detail() : list);
    ui.split = true;
    await ui.load('#popups/' + id);
    const firstLink = ui.get('list').children[0].children[0];
    let respond;
    api.request = url => url.includes(next.id) ? new Promise(resolve => { respond = resolve; }) : Promise.resolve(list);
    const pending = ui.load('#popups/' + next.id);
    assert.equal(ui.get('form').hidden, false);
    assert.equal(ui.get('form').inert, true);
    assert.equal(ui.get('title').textContent, first.name);
    assert.equal(ui.get('loading').hidden, false);
    respond({ ...detail(), campaign: next });
    await pending;
    assert.equal(ui.get('form').inert, false);
    assert.equal(ui.get('title').textContent, next.name);
    assert.equal(ui.get('title').focused, true);
    assert.equal(ui.get('list').children[0].children[0], firstLink);
    assert.equal(firstLink.getAttribute('aria-current'), undefined);
    assert.equal(ui.get('list').children[1].children[0].getAttribute('aria-current'), 'page');
    api.request = async () => { throw new Error('Offline'); };
    await ui.load('#popups/' + id);
    assert.equal(ui.get('form').hidden, true);
    assert.equal(ui.get('form').inert, false);
    assert.equal(ui.get('retry').hidden, false);
});
test('publication only sends saved tokens and requires explicit confirmation', async () => {
    const { ui, api } = setup(async () => detail()); await ui.load('#popups/' + id); let calls = 0;
    api.request = async (url, input) => { calls++; assert.match(url, /\/publish\?locale=de-DE$/); assert.deepEqual(input, { version: 2, schemaHash: 'hash' }); return detail(); };
    ui.dirty = true; await ui.transition('publish'); assert.equal(calls, 0);
    ui.dirty = false; dialogs.confirm = () => false; await ui.transition('publish'); assert.equal(calls, 0);
    dialogs.confirm = () => true; await ui.transition('publish'); assert.equal(calls, 1);
});
test('retry saves the latest corrected inputs and UTC seconds survive a round trip', async () => {
    const { ui, api } = setup(async () => detail()); await ui.load('#popups/' + id);
    api.request = async () => { throw new Error('Offline'); }; await ui.save();
    ui.get('name').value = 'Latest edit'; ui.get('startsAt').value = '2090-01-01T12:30:45';
    api.request = async (url, form) => { const input = JSON.parse(form.get('payload')); assert.equal(input.name, 'Latest edit'); assert.equal(input.startsAt, '2090-01-01T12:30:45Z'); return detail(); };
    await ui.retry(); assert.equal(ui.get('success').hidden, false);
});
test('readonly, language guards, navigation and stale responses preserve campaign isolation', async () => {
    const { ui, api } = setup(async () => ({ ...detail(), canEdit: false })); await ui.load('#popups/' + id);
    assert.equal(ui.get('settings').disabled, true); let calls = 0; api.request = async () => { calls++; }; await ui.save(); assert.equal(calls, 0);
    ui.dirty = true; dialogs.confirm = () => false; api.contentLocale = 'en-GB'; await ui.load('#popups'); assert.equal(api.contentLocale, 'de-DE'); assert.equal(location.hash, '#popups/' + id);
    ui.dirty = false; let complete; api.request = () => new Promise(resolve => { complete = resolve; }); const pending = ui.load('#popups'); ui.reset(); complete(overview()); await pending;
    assert.equal(ui.data, null); assert.equal(ui.get('overview').hidden, true);
});
function publicFixture(response) {
    const state = fixture(async () => ({})); const original = state.root.querySelector;
    state.root.dataset.endpoint = '/api/v1/popups?pageKey=home&locale=de-DE'; state.root.dataset.basePath = '';
    state.root.querySelector = selector => original(selector.startsWith('#') ? selector : '#public-' + /data-popup-([^\]]+)/.exec(selector)[1]);
    document.addEventListener = document.removeEventListener = window.addEventListener = () => {}; document.hidden = false;
    document.querySelector = () => null; document.activeElement = { isConnected: true, focus() {} };
    globalThis.fetch = response; const ui = new WebsitePopups(state.root); return { ...state, ui };
}
test('public popup delivery handles empty/error/retry without tracking storage or HTML injection', async () => {
    const { ui } = publicFixture(async (url, options) => { assert.equal(options.cache, 'no-store'); assert.equal(options.credentials, 'omit'); return { ok: true, json: async () => ({ data: { popup: null, serverTime: Date.now() / 1000 } }) }; });
    await ui.load(); assert.equal(ui.get('empty').hidden, false);
    globalThis.fetch = async () => { throw new Error('Offline'); }; await ui.load(); assert.equal(ui.get('error').hidden, false);
    globalThis.fetch = async () => ({ ok: true, json: async () => ({ data: { serverTime: Date.now() / 1000, popup: { label: '<Literal>', delay: 0, endsAt: null, definitions: { text: { type: 'text' } }, elements: { text: '<script>' }, media: [] } } }) });
    await ui.load(); ui.open(); assert.equal(ui.dialog.open, true); assert.equal(ui.root.querySelector('#website-popup-title').textContent, '<Literal>');
    assert.equal(ui.get('content').children[0].textContent, '<script>'); ui.close(); assert.equal(ui.dialog.open, false); ui.destroy();
});
test('public popup delay/expiry and cancelled late requests cannot open an obsolete dialog', async () => {
    const { ui } = publicFixture(async () => ({ ok: true, json: async () => ({ data: { serverTime: Date.now() / 1000, popup: { label: 'Popup', delay: 60, endsAt: null, definitions: {}, elements: {}, media: [] } } }) }));
    await ui.load(); ui.open(); assert.notEqual(ui.dialog.open, true); ui.popup.endsAt = '2000-01-01T00:00:00Z'; ui.visibility(); assert.equal(ui.popup, null);
    let complete; globalThis.fetch = () => new Promise(resolve => { complete = resolve; }); const pending = ui.load(); ui.destroy();
    complete({ ok: true, json: async () => ({ data: { serverTime: Date.now() / 1000, popup: null } }) }); await pending;
    assert.notEqual(ui.dialog.open, true);
});

test('target pages are an explicit choice: all pages, or at least one ticked page', async () => {
    const { ui } = setup(async () => ({ ...detail(), pages: { home: { label: 'Home' }, blog: { label: 'Blog' } } }));
    await ui.load('#popups/' + id);
    const targets = ui.form.targets;
    assert.equal(ui.get('scope-all').checked, true); assert.equal(ui.get('page-options').hidden, true);
    assert.deepEqual(targets.value(), [], 'all pages are sent as an empty list');
    ui.get('scope-all').checked = false; ui.get('scope-some').checked = true; ui.get('scope-some').events.change();
    assert.equal(ui.get('page-options').hidden, false);
    assert.throws(() => targets.value(), error => error.status === 422 && /Alle Seiten/.test(error.fields.pageKeys));
    targets.boxes.find(box => box.key === 'blog').input.checked = true;
    assert.deepEqual(targets.value(), ['blog']);
    targets.render({ home: { label: 'Home' }, blog: { label: 'Blog' } }, ['home']);
    assert.equal(ui.get('scope-some').checked, true);
    assert.deepEqual(targets.value(), ['home'], 'saved selections are restored');
});

test('the editor header shows the campaign state as a labelled chip', async () => {
    const { ui } = setup(async () => detail());
    await ui.load('#popups/' + id);
    assert.equal(ui.get('state').textContent, 'Deaktiviert'); assert.equal(ui.get('state').dataset.status, 'draft');
    const fresh = setup(async () => overview()); await fresh.ui.load('#popups/new');
    assert.equal(fresh.ui.get('state').textContent, 'Neu'); assert.equal(fresh.ui.get('publication').textContent, 'Noch nicht gespeichert.');
});
