import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
const source = await readFile(new URL('../public/assets/js/dashboard/content.js', import.meta.url), 'utf8');
const encode = text => `data:text/javascript;base64,${Buffer.from(text).toString('base64')}`;
const form = encode(await readFile(new URL('../public/assets/js/dashboard/content-form.js', import.meta.url), 'utf8'));
const view = encode(await readFile(new URL('../public/assets/js/dashboard/content-view.js', import.meta.url), 'utf8'));
const { ContentBrowser, contentKey } = await import(encode(source.replace("'./content-form.js'", JSON.stringify(form)).replace("'./content-view.js'", JSON.stringify(view))));

function fixture(request) {
    const nodes = {};
    function node() {
        const item = { children: [], attributes: {}, events: {}, dataset: {}, hidden: true, value: '',
            append(...children) { this.children.push(...children); }, replaceChildren(...children) { this.children = children; },
            addEventListener(key, callback) { this.events[key] = callback; },
            setAttribute(key, value) { this.attributes[key] = value; }, removeAttribute(key) { delete this.attributes[key]; },
            focus() { this.focused = true; } };
        Object.defineProperty(item, 'id', { get() { return this._id; }, set(value) { this._id = value; nodes[value] = this; } });
        return item;
    }
    const root = node(); root.querySelector = selector => nodes[selector.slice(1)] ??= node();
    globalThis.document = { createElement: node };
    globalThis.location = { hash: '#content' };
    globalThis.window = { confirm: () => true };
    globalThis.history = { pushState(a, b, hash) { location.hash = hash; }, replaceState(a, b, hash) { location.hash = hash; } };
    const api = { contentLocale: 'de-DE', request };
    return { browser: new ContentBrowser(root, api), nodes, api };
}
const definition = { type: 'text', label: 'Titel', order: 0 };
const detail = (key = 'home') => ({ key, label: key, path: '/', locale: 'de-DE', values: { title: '', seo: {}, version: 0 },
    titleDefinition: definition, seoFields: {}, sections: [], canEdit: true, schemaHash: 'hash', defaultTitle: 'Default' });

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
    window.confirm = () => false; await browser.load('#content', true);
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
