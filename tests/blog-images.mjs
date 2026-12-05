import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fixture, detail } from './Feature/Content/ui-fixture.mjs';

const hash = '#content/journal/blog/posts/' + 'a'.repeat(32);
const page = () => ({ ...detail('journal'), blog: { topic: 'garden', label: 'Gartenblog' } });
const saved = 'b'.repeat(32);

test('new body images upload after the element files; saved ones keep their media ID', async () => {
    const post = { id: 'a'.repeat(32), version: 1, title: 'Titel', body: 'Text', media: [{ id: saved, url: `/media/${saved}/file` }],
        bodyDelta: { ops: [{ insert: 'Text\n' }, { insert: { figure: { mediaId: saved, alt: 'Alt', size: 'wide', width: 10, height: 5 } } }, { insert: '\n' }] } };
    const { browser, api } = fixture(async url => url.startsWith('/api/v1/posts/') ? { ...page(), post } : page());
    globalThis.URL.createObjectURL = file => `blob:${file.name}`;
    await browser.load(hash);
    const images = browser.blog.richText.images;
    assert.equal(images.source({ mediaId: saved }), `/media/${saved}/file`);
    const file = new File(['x'], 'neu.png', { type: 'image/png' });
    const quill = browser.blog.richText.quill;
    quill.setContents({ ops: [...post.bodyDelta.ops.slice(0, 2), { insert: { figure: { pending: images.keep(file), size: 'text', caption: 'Neu' } } }, { insert: '\n' }] });
    assert.equal(images.source({ pending: 'p0' }), 'blob:neu.png');
    const form = new FormData(); form.append('payload', '{}'); form.append('f0', new File(['y'], 'cover.png'));
    browser.blog.elements.payload = () => form;
    const request = browser.blog.request(), payload = JSON.parse(request.get('payload'));
    assert.deepEqual(payload.bodyDelta.ops[1].insert.figure, { mediaId: saved, alt: 'Alt', size: 'wide', width: 10, height: 5 });
    assert.deepEqual(payload.bodyDelta.ops[2].insert.figure, { size: 'text', caption: 'Neu', upload: 'f1' });
    assert.equal(request.get('f1').name, 'neu.png'); assert.equal(payload.body, 'Text\n');
});

test('wrong types, oversized files and more than 30 images are refused before anything is inserted', async () => {
    const { browser } = fixture(async url => url.startsWith('/api/v1/posts/') ? { ...page(), post: { id: 'a'.repeat(32), version: 1, title: 'T', body: '' } } : page());
    await browser.load(hash);
    const images = browser.blog.richText.images; let shown = '';
    browser.error = error => { shown = error.message; };
    images.insert(null, [new File(['x'], 'a.gif', { type: 'image/gif' })]);
    assert.match(shown, /PNG-, JPEG- oder WebP/);
    const big = new File(['x'], 'b.png', { type: 'image/png' }); Object.defineProperty(big, 'size', { value: 21 * 1024 * 1024 });
    images.insert(null, [big]); assert.match(shown, /20 MB/);
    images.insert(null, Array.from({ length: 31 }, () => new File(['x'], 'c.png', { type: 'image/png' })));
    assert.match(shown, /Maximal 30 Bilder/);
    assert.equal(images.files.size, 0);
});
