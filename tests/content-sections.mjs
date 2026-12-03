import { dialogs } from '../public/assets/js/dashboard/action-dialog.js';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fixture, detail, contentRoute } from './Feature/Content/ui-fixture.mjs';

const data = () => ({ ...detail(), sections: [
    { key: 'hero', label: 'Titelbereich', elementCount: 2, elements: [
        { key: 'headline', label: '<script>Überschrift</script>', type: 'text' },
        { key: 'cards', label: 'Karten', type: 'container', elementCount: 3, repeatable: true },
    ] },
    { key: 'empty', label: 'Leerer Abschnitt', elementCount: 0, elements: [] },
] });

test('section deep links have distinct safe page and section identities', () => {
    for (const prefix of ['content', 'pages']) {
        assert.deepEqual(contentRoute(`#${prefix}/home/sections/hero`), { key: 'home', section: 'hero' });
    }
    for (const hash of ['#content/home/sections/../hero', '#content/home/sections/%2f', '#content/home/sections/hero/extra']) {
        assert.deepEqual(contentRoute(hash), { key: '', section: '' });
    }
});

test('clicking a section navigates via AJAX and back restores page details', async () => {
    let calls = 0;
    const { browser, nodes } = fixture(async () => { calls++; return data(); });
    await browser.load('#content/home');
    const link = nodes['content-sections'].children[0].children[0];
    assert.equal(link.href, '#content/home/sections/hero');
    let prevented = false;
    await browser.navigate({ target: { closest: () => link }, button: 0, preventDefault() { prevented = true; } });
    await Promise.resolve();
    assert.equal(prevented, true); assert.equal(location.hash, link.href);
    assert.equal(nodes['content-section'].hidden, false); assert.equal(nodes['content-detail'].hidden, true);
    assert.equal(nodes['content-section-title'].textContent, 'Titelbereich');
    assert.equal(nodes['content-section-title'].focused, true);
    assert.equal(nodes['content-page-back'].href, '#content/home');
    assert.equal(nodes['content-element-fields'].disabled, false);
    location.hash = '#content/home'; await browser.load(location.hash);
    assert.equal(nodes['content-section'].hidden, true); assert.equal(nodes['content-detail'].hidden, false);
    assert.equal(nodes['content-page-back'].hidden, true); assert.equal(calls, 3);
});

test('empty, missing and failed section navigation expose recovery and preserve language', async () => {
    let url;
    const { browser, nodes, api } = fixture(async path => { url = path; return data(); });
    await browser.load('#content/home/sections/empty');
    assert.equal(nodes['content-section-empty'].hidden, false);
    api.contentLocale = 'en-GB'; await browser.load('#content/home/sections/hero');
    assert.match(url, /\?locale=en-GB$/);
    await browser.load('#content/home/sections/missing');
    assert.equal(nodes['content-error'].hidden, false); assert.equal(nodes['content-section'].hidden, true);
    assert.equal(nodes['content-page-back'].href, '#content/home');
    assert.match(nodes['content-error-message'].textContent, /nicht mehr/);
    api.request = async () => { throw new Error('Offline'); };
    await browser.load('#content/home/sections/hero');
    assert.equal(nodes['content-retry'].hidden, false);
    api.request = async () => data(); await browser.retry();
    assert.equal(nodes['content-error'].hidden, true); assert.equal(nodes['content-section'].hidden, false);
});

test('page and section views stay in place until the requested view is ready', async () => {
    const { browser, nodes, api } = fixture(async () => data());
    browser.split = true;
    await browser.load('#content/home');
    let respond;
    api.request = () => new Promise(resolve => { respond = resolve; });
    const opening = browser.load('#content/home/sections/hero');
    assert.equal(nodes['content-detail'].hidden, false);
    assert.equal(nodes['content-split'].dataset.view, 'detail');
    assert.equal(nodes['content-split'].inert, true);
    assert.equal(nodes['content-loading'].hidden, false);
    respond(data());
    await opening;
    assert.equal(nodes['content-detail'].hidden, true);
    assert.equal(nodes['content-section'].hidden, false);
    assert.equal(nodes['content-split'].inert, false);
    assert.equal(nodes['content-section-title'].focused, true);

    const returning = browser.load('#content/home');
    assert.equal(nodes['content-section'].hidden, false);
    assert.equal(nodes['content-split'].dataset.view, 'focus');
    respond(data());
    await returning;
    assert.equal(nodes['content-section'].hidden, true);
    assert.equal(nodes['content-detail'].hidden, false);
});

test('switching pages keeps the current detail and sidebar links in place while loading', async () => {
    const pages = [detail('home'), detail('contact')];
    const { browser, nodes, api } = fixture(async path => path.includes('/home') ? data() : { pages, locale: 'de-DE' });
    browser.split = true;
    await browser.load('#content/home');
    const firstLink = nodes['content-pages'].children[0].children[0];
    nodes['content-pages'].querySelectorAll = () => nodes['content-pages'].children.map(item => item.children[0]);
    let respond;
    api.request = () => new Promise(resolve => { respond = resolve; });
    const switching = browser.load('#content/contact');
    assert.equal(nodes['content-detail'].hidden, false);
    assert.equal(nodes['content-title'].textContent, 'home');
    respond(pages[1]);
    await switching;
    assert.equal(nodes['content-title'].textContent, 'contact');
    assert.equal(nodes['content-pages'].children[0].children[0], firstLink);
    assert.equal(firstLink.getAttribute('aria-current'), undefined);
    assert.equal(nodes['content-pages'].children[1].children[0].getAttribute('aria-current'), 'page');
});

test('section navigation protects unsaved metadata, rejects writes and ignores stale responses', async () => {
    let finish;
    const { browser, nodes, api } = fixture(async () => data());
    await browser.load('#content/home'); browser.dirty = true;
    dialogs.confirm = () => false; await browser.load('#content/home/sections/hero');
    assert.equal(location.hash, '#content/home'); assert.equal(browser.dirty, true);
    dialogs.confirm = () => true; await browser.load('#content/home/sections/hero');
    let writes = 0; api.request = async () => { writes++; }; await browser.save(); assert.equal(writes, 0);
    api.request = () => new Promise(resolve => { finish = resolve; });
    const old = browser.load('#content/home/sections/empty');
    assert.equal(nodes['content-loading'].hidden, false);
    api.request = async () => data(); await browser.load('#content/home');
    finish(data()); await old;
    assert.equal(nodes['content-detail'].hidden, false); assert.equal(nodes['content-section'].hidden, true);
});
