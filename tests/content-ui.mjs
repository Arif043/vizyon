import { dialogs } from '../public/assets/js/dashboard/action-dialog.js';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { fixture, definition, detail, contentKey } from './Feature/Content/ui-fixture.mjs';

test('content links accept legacy page hashes and reject unsafe identifiers', () => {
    assert.equal(contentKey('#pages/home'), 'home'); assert.equal(contentKey('#content/home'), 'home');
    for (const hash of ['#content/__proto__', '#content/../../x', '#content/home/other', '#general']) assert.equal(contentKey(hash), '');
});

test('overview has visible loading, empty, success, search and retry states', async () => {
    let finish;
    const { browser, nodes, api } = fixture(() => new Promise(resolve => { finish = resolve; }));
    const pending = browser.load('#content');
    assert.equal(nodes['content-loading'].hidden, false);
    finish({ configured: false, pages: [] }); await pending;
    assert.equal(nodes['content-empty'].hidden, false);
    assert.match(nodes['content-empty-message'].textContent, /config\/cms.json/);
    api.request = async () => ({ configured: true, pages: [{ key: 'home', label: '<script>literal</script>', path: '/', title: '', sectionCount: 0 }] });
    await browser.load('#content', true);
    assert.equal(nodes['content-overview'].hidden, false);
    assert.equal(nodes['content-pages'].children[0].children[0].children[0].textContent, '<script>literal</script>');
    nodes['content-search'].value = 'missing'; browser.view.filter();
    assert.equal(nodes['content-no-results'].hidden, false);
    api.request = async () => { throw new Error('Offline'); };
    await browser.load('#content', true);
    assert.equal(nodes['content-error'].hidden, false); assert.equal(nodes['content-retry'].hidden, false);
    api.request = async () => ({ configured: true, pages: [] }); await browser.retry();
    assert.equal(nodes['content-error'].hidden, true);
});

test('detail metadata saves without document navigation and protects readonly access', async () => {
    let calls = 0;
    const { browser, nodes, api } = fixture(async () => { calls++; return detail(); });
    await browser.load('#content/home');
    assert.equal(nodes['content-title'].focused, true);
    nodes['content-field-title'].value = 'New title';
    api.request = async (path, payload) => { calls++; assert.equal(payload.title, 'New title'); return { ...detail(), values: { title: payload.title, seo: {}, version: 1 } }; };
    await browser.save(); assert.equal(nodes['content-success'].hidden, false);
    assert.equal(browser.data.values.version, 1);
    browser.data.canEdit = false; await browser.save(); assert.equal(calls, 2);
});

test('errors retain drafts and field links; conflicts offer explicit reload instead of overwrite', async () => {
    const { browser, nodes, api } = fixture(async () => detail());
    await browser.load('#content/home');
    nodes['content-field-title'].value = 'Draft'; browser.dirty = true;
    api.request = async () => { throw Object.assign(new Error('Invalid title'), { status: 422, fields: { title: 'Please check' } }); };
    await browser.save();
    assert.equal(nodes['content-field-title'].value, 'Draft');
    assert.equal(nodes['content-field-title'].attributes['aria-invalid'], 'true');
    assert.equal(nodes['content-error-fields'].children.length, 1);
    api.request = async () => { throw Object.assign(new Error('Changed elsewhere'), { status: 409 }); };
    await browser.save(); assert.equal(nodes['content-reload'].hidden, false); assert.equal(nodes['content-retry'].hidden, true);
    dialogs.confirm = () => false; await browser.load('#content', true);
    assert.equal(nodes['content-field-title'].value, 'Draft'); assert.equal(location.hash, '#content/home');
});

test('late responses cannot replace the current page and duplicate saves are suppressed', async () => {
    let finish;
    const { browser, nodes, api } = fixture(() => new Promise(resolve => { finish = resolve; }));
    const old = browser.load('#content/home');
    api.request = async () => detail('services'); await browser.load('#content/services');
    finish(detail('home')); await old;
    assert.equal(nodes['content-title'].textContent, 'services');
    let calls = 0;
    api.request = () => { calls++; return new Promise(resolve => { finish = resolve; }); };
    const pending = browser.save(); await browser.save(); assert.equal(calls, 1);
    finish(detail('services')); await pending;
    browser.reset(); assert.equal(browser.data, null); assert.equal(nodes['content-fields'].children.length, 0);
});

test('leaving a panel suppresses late focus changes and language restoration cannot recurse while saving', async () => {
    let finish;
    const { browser, nodes, api } = fixture(() => new Promise(resolve => { finish = resolve; }));
    const pending = browser.load('#content/home'); browser.suspend();
    finish(detail()); await pending;
    assert.equal(nodes['content-title']?.focused, undefined); assert.equal(browser.loaded, false);
    browser.data = detail(); browser.hash = '#content/home'; browser.saving = true;
    api.contentLocale = 'en-GB'; let restorations = 0;
    browser.restoreLocale = locale => { restorations++; api.contentLocale = locale; browser.load('#content/home'); };
    await browser.load('#content/home'); assert.equal(restorations, 1); assert.equal(api.contentLocale, 'de-DE');
});

test('SEO uses a compact summary and a native dialog that preserves unsaved fields without refetching', async () => {
    let calls = 0;
    const data = { ...detail(), seoFields: { description: { ...definition, label: 'Beschreibung', multiline: true } } };
    const { browser, nodes } = fixture(async () => { calls++; return data; });
    await browser.load('#content/home');
    assert.equal(nodes['content-fields'].children.length, 2);
    assert.equal(nodes['content-seo-fields'].children.length, 2);
    assert.match(nodes['content-seo-summary'].textContent, /0 von 1/);
    nodes['content-seo-open'].events.click();
    assert.equal(nodes['content-seo-dialog'].open, true);
    nodes['content-field-seo-description'].value = 'Ungespeicherter Entwurf';
    delete nodes['content-detail'].attributes['data-push'];
    browser.dirty = true; nodes['content-seo-close'].events.click();
    assert.equal(nodes['content-seo-dialog'].open, false);
    assert.equal(nodes['content-detail'].attributes['data-push'], 'back', 'Closing slides the page back in from the left.');
    assert.equal(nodes['content-seo-open'].focused, true);
    nodes['content-seo-open'].events.click();
    assert.equal(nodes['content-field-seo-description'].value, 'Ungespeicherter Entwurf');
    assert.equal(browser.dirty, true); assert.equal(calls, 1);
    browser.dialog.setBusy(true);
    let prevented = false;
    nodes['content-seo-dialog'].events.cancel({ preventDefault() { prevented = true; } });
    assert.equal(prevented, true); assert.equal(nodes['content-seo-dialog'].open, true);
    assert.equal(nodes['content-seo-close'].disabled, true);
    browser.dialog.setBusy(false); nodes['content-seo-dialog'].events.cancel({ preventDefault() {} });
    assert.equal(nodes['content-seo-dialog'].open, false);
});

test('SEO validation opens the dialog, links its field and leaves retry feedback reachable', async () => {
    const data = { ...detail(), seoFields: { description: definition } };
    const { browser, nodes, api } = fixture(async () => data);
    await browser.load('#content/home');
    api.request = async () => { throw Object.assign(new Error('Beschreibung prüfen'), { status: 422, fields: { 'seo.description': 'Zu lang' } }); };
    await browser.save();
    assert.equal(nodes['content-seo-dialog'].open, true);
    assert.equal(nodes['content-error'].focused, true);
    assert.equal(nodes['content-field-seo-description'].attributes['aria-invalid'], 'true');
    nodes['content-error-fields'].children[0].children[0].events.click({ preventDefault() {} });
    assert.equal(nodes['content-field-seo-description'].focused, true);
    api.request = async () => { throw Object.assign(new Error('Titel prüfen'), { status: 422, fields: { title: 'Zu lang' } }); };
    await browser.save();
    assert.equal(nodes['content-seo-dialog'].open, false);
    assert.equal(nodes['content-title-dialog'].open, true);
    assert.equal(nodes['content-error'].focused, true);
    browser.data.canEdit = false; browser.form.render(browser.data);
    assert.equal(nodes['content-seo-save'].hidden, true);
    assert.equal(nodes['content-seo-fields'].disabled, true);
    assert.equal(nodes['content-seo-readonly'].hidden, false);
});

test('content template exposes a named responsive SEO dialog without inline styling', async () => {
    const template = await readFile(new URL('../templates/dashboard/content.php', import.meta.url), 'utf8');
    assert.match(template, /<dialog id="content-seo-dialog" class="seo-dialog content-seo-dialog" data-page aria-labelledby="content-seo-dialog-title"/);
    assert.match(template, /id="content-seo-open" class="settings-row-link"[^>]*aria-controls="content-seo-dialog"/);
    assert.match(template, /id="content-title-open" class="settings-row-link"[^>]*aria-controls="content-title-dialog"/);
    assert.equal((template.match(/class="content-setting-row"/g) || []).length, 3);
    assert.doesNotMatch(template, /\sstyle=/);
});

test('title uses the same dialog behavior as SEO and displays the website fallback', async () => {
    const { browser, nodes } = fixture(async () => detail());
    await browser.load('#content/home');
    assert.match(nodes['content-title-summary'].textContent, /Website-Standardtitel: Default/);
    nodes['content-title-open'].events.click();
    assert.equal(nodes['content-title-dialog'].open, true);
    nodes['content-field-title'].value = 'Neuer Titel'; browser.dirty = true;
    nodes['content-title-close'].events.click();
    assert.equal(nodes['content-title-open'].focused, true);
    nodes['content-title-open'].events.click();
    assert.equal(nodes['content-field-title'].value, 'Neuer Titel');
    browser.dialog.setBusy(true); nodes['content-title-close'].events.click();
    assert.equal(nodes['content-title-dialog'].open, true);
    browser.dialog.setBusy(false); browser.dialog.open('seo');
    assert.equal(nodes['content-title-dialog'].open, false);
    assert.equal(nodes['content-seo-dialog'].open, true);
    browser.form.render({ ...detail(), titleDefinition: null });
    assert.equal(nodes['content-title-open'].hidden, true);
    assert.equal(nodes['content-save'].hidden, true);
});
