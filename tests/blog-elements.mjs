import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { fixture, detail } from './Feature/Content/ui-fixture.mjs';

const hash = '#content/journal/blog/posts/new';
const page = elements => ({ ...detail('journal'), blog: { topic: 'garden', label: 'Blog', elements } });

test('only Quill is fixed; a blog without configured elements saves without a title or excerpt', async () => {
    const { browser, nodes, api } = fixture(async () => page({}));
    await browser.load(hash);
    assert.equal(nodes['content-blog-custom'].hidden, true);
    assert.equal(browser.blog.elements.controls.size, 0);
    browser.blog.richText.quill.userContents({ ops: [{ insert: 'Nur Editor\n' }] });
    api.request = async (url, form) => {
        const payload = JSON.parse(form.get('payload'));
        assert.equal(payload.title, undefined); assert.equal(payload.excerpt, undefined);
        assert.deepEqual(payload.elements, {}); assert.equal(payload.body, 'Nur Editor');
        return { ...page({}), post: { id: 'a'.repeat(32), version: 1, body: payload.body, bodyDelta: payload.bodyDelta, elements: {} } };
    };
    await browser.blog.save(); assert.equal(nodes['content-success'].hidden, false);
    const html = await readFile(new URL('../templates/dashboard/blog.php', import.meta.url), 'utf8');
    assert.doesNotMatch(html, /id="content-blog-(?:title|excerpt)"/);
});

test('configured post fields share section controls and save files atomically with Quill content', async () => {
    const definitions = {
        headline: { type: 'text', label: 'Eigene Überschrift', order: 0 },
        price: { type: 'number', label: 'Preis', order: 1 },
        cover: { type: 'image', label: 'Titelbild', order: 2 },
        details: { type: 'container', label: 'Details', order: 3, elements: { note: { type: 'text', label: 'Notiz', order: 0 } } },
    };
    const { browser, nodes, api } = fixture(async () => page(definitions));
    await browser.load(hash);
    assert.equal(nodes['content-blog-custom'].hidden, false);
    assert.equal(browser.blog.elements.controls.get('elements.headline').label, 'Eigene Überschrift');
    const state = browser.blog.elements.state;
    state.headline.value = 'Aus der Config'; state.price.value = '0'; state.cover.file = new Blob(['image'], { type: 'image/png' }); state.cover.alt = 'Titelbild';
    nodes[`element-${state.cover.id}-alt`].value = 'Titelbild';
    browser.blog.richText.quill.userContents({ ops: [{ insert: 'Inhalt\n' }] });
    api.request = async (url, form) => {
        const payload = JSON.parse(form.get('payload'));
        assert.equal(payload.elements.headline, 'Aus der Config'); assert.equal(payload.elements.price, 0);
        assert.equal(payload.elements.cover.upload, 'f0'); assert.equal(form.get('f0').size, 5);
        assert.equal(payload.bodyDelta.ops[0].insert, 'Inhalt\n');
        throw Object.assign(new Error('Bitte prüfen'), { status: 422, fields: { 'elements.headline': 'Feld prüfen', body: 'Text prüfen' } });
    };
    await browser.blog.save();
    assert.equal(browser.blog.elements.state.cover.file.size, 5);
    assert.equal(browser.blog.elements.controls.get('elements.headline').input.attributes['aria-invalid'], 'true');
    assert.equal(nodes['content-blog-body'].attributes['aria-invalid'], 'true');
    assert.equal(nodes['content-blog-element-errors'].children.length, 1);
    assert.equal(nodes['content-element-errors'].children.length, 1);
});
