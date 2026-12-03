import { test } from 'node:test';
import assert from 'node:assert/strict';
import { RobotsSettings } from '../public/assets/js/dashboard/robots.js';
import { LlmsSettings } from '../public/assets/js/dashboard/llms.js';

function element(id = '') {
    return { id, hidden: true, value: '', dataset: {}, events: {}, children: [],
        addEventListener(name, callback) { this.events[name] = callback; },
        setAttribute(name, value) { this[name] = value; }, removeAttribute(name) { delete this[name]; },
        focus() { this.focused = true; }, reportValidity() { return true; },
        showModal() { this.open = true; }, close() { this.open = false; this.events.close?.(); },
        append(item) { this.children.push(item); }, replaceChildren() { this.children = []; } };
}
globalThis.document = { createElement: () => element() };
const saved = { content: 'User-agent: *\nDisallow: /private/\n', defaultContent: 'User-agent: *\nDisallow: /admin\n',
    usingDefault: false, url: '/robots.txt' };

function fixture(api = { request: async () => saved }, key = 'robots') {
    const nodes = {};
    const get = id => nodes[id] ??= element(id);
    const field = get(`${key}-content`); field.dataset.field = 'content';
    const root = { querySelector: selector => get(selector.slice(1)), querySelectorAll: () => [field] };
    const section = new (key === 'robots' ? RobotsSettings : LlmsSettings)(root, api);
    return { section, get };
}

test('llms.txt loads, retries, publishes and withdraws using the same editor', async () => {
    let respond;
    const api = { request: () => new Promise((resolve, reject) => { respond = { resolve, reject }; }) };
    const { section, get } = fixture(api, 'llms');
    const empty = { content: '', published: false, url: '/site/llms.txt' };
    section.setAccess(true);
    const opening = section.open();
    assert.equal(get('llms-loading').hidden, false);
    respond.reject(new Error('Offline'));
    await opening;
    assert.equal(get('llms-error').focused, true);
    api.request = async () => empty;
    await section.retry();
    assert.equal(get('llms-empty').hidden, false);
    assert.equal(get('llms-public').hidden, true);
    api.request = async (path, { content }) => {
        assert.equal(path, '/api/v1/admin/settings/llms');
        return { ...empty, content, published: Boolean(content) };
    };
    get('llms-content').value = '# Beispiel';
    await section.save();
    assert.equal(get('llms-public').hidden, false);
    assert.equal(get('llms-public-link').href, '/site/llms.txt');
    assert.equal(get('llms-success').hidden, false);
    get('llms-content').value = '';
    await section.save();
    assert.equal(get('llms-public').hidden, true);
    assert.equal(get('llms-success').textContent, 'llms.txt ist ausgeblendet.');
});

test('robots dialog shows loading, loaded values, public link and default/empty states', async () => {
    let finish;
    const { section, get } = fixture({ request: () => new Promise(resolve => { finish = resolve; }) });
    section.setAccess(true);
    const opening = section.open();
    assert.equal(get('robots-dialog').open, true);
    assert.equal(get('robots-loading').hidden, false);
    assert.equal(get('robots-fields').disabled, true);
    finish(saved);
    await opening;
    assert.equal(get('robots-form').hidden, false);
    assert.equal(get('robots-content').value, saved.content);
    assert.equal(get('robots-public').href, '/robots.txt');
    section.render({ ...saved, usingDefault: true });
    assert.match(get('robots-empty').textContent, /Standardvorlage/);
    section.render({ ...saved, content: '' });
    assert.match(get('robots-empty').textContent, /Crawling ist erlaubt/);
});

test('read failures expose a focused error and can be retried', async () => {
    const { section, get } = fixture({ request: async () => { throw new Error('Offline'); } });
    await section.open();
    assert.equal(get('robots-error').hidden, false);
    assert.equal(get('robots-error').focused, true);
    section.api.request = async () => saved;
    await section.retry();
    assert.equal(get('robots-error').hidden, true);
    assert.equal(get('robots-content').value, saved.content);
});

test('save posts only crawler settings and renders the successful result', async () => {
    const calls = [];
    const { section, get } = fixture({ request: async (path, payload) => { calls.push([path, payload]); return { ...saved, content: payload?.content ?? saved.content }; } });
    section.setAccess(true);
    await section.open();
    get('robots-content').value = 'User-agent: *\nDisallow: /internal/';
    await section.save();
    assert.deepEqual(calls[1], ['/api/v1/admin/settings/robots', { content: 'User-agent: *\nDisallow: /internal/' }]);
    assert.equal(get('robots-success').hidden, false);
});

test('failed writes preserve text and provide linked field errors', async () => {
    const { section, get } = fixture();
    section.setAccess(true);
    await section.open();
    get('robots-content').value = 'Keep this draft';
    section.api.request = async () => { throw Object.assign(new Error('Zu lang'), { fields: { content: 'Bitte kürzen.' } }); };
    await section.save();
    assert.equal(get('robots-content').value, 'Keep this draft');
    assert.equal(get('robots-content')['aria-invalid'], 'true');
    assert.equal(get('robots-content-error').hidden, false);
    assert.equal(get('robots-error-links').children.length, 1);
});

test('standard template is a local draft until save and further editing removes reset mode', async () => {
    const { section, get } = fixture();
    section.setAccess(true);
    await section.open();
    get('robots-default').events.click();
    assert.equal(get('robots-content').value, saved.defaultContent);
    assert.deepEqual(section.payload(), { content: null });
    get('robots-content').events.input();
    assert.deepEqual(section.payload(), { content: saved.defaultContent });
    assert.match(get('robots-empty').textContent, /Ungespeicherte/);
});

test('readonly roles cannot save or restore defaults; closing preserves draft text', async () => {
    const { section, get } = fixture();
    await section.open();
    section.api.request = () => assert.fail('No mutation allowed.');
    get('robots-content').value = 'Local draft';
    get('robots-default').events.click();
    await section.save();
    section.close();
    await section.open();
    assert.equal(get('robots-content').value, 'Local draft');
    assert.equal(get('robots-fields').disabled, true);
});

test('the sitemap status explains itself and is never editable', async () => {
    const { sitemapText } = await import('../public/assets/js/dashboard/robots.js');
    assert.match(sitemapText({ available: true, count: 12 }), /^Aktiv · 12 URLs · aktualisiert sich automatisch/);
    assert.match(sitemapText({ available: true, count: 1 }), /1 URL ·/);
    assert.equal(sitemapText({ available: false, reason: 'origin' }), 'Keine Sitemap.');
    assert.match(sitemapText({ available: false, reason: 'noindex' }), /Nicht indexieren/);
    assert.match(sitemapText({ available: false, reason: 'empty' }), /keine indexierbaren Seiten/);
});
