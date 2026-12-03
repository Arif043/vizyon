import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { fixture, detail } from './Feature/Content/ui-fixture.mjs';

const hash = '#content/journal/blog/posts/' + 'a'.repeat(32);
const page = () => ({ ...detail('journal'), blog: { topic: 'garden', label: 'Gartenblog' } });
const delta = { ops: [{ insert: 'Fett', attributes: { bold: true } }, { insert: '\n' }] };

test('mobile editor uses fluid touch-sized tools and a viewport-aware growing writing surface', async () => {
    const css = await readFile(new URL('../resources/css/blog-editor.css', import.meta.url), 'utf8');
    assert.match(css, /\.blog-toolbar\s*\{[^}]*repeat\(auto-fit, minmax\(var\(--touch-target\), 1fr\)\)/);
    assert.match(css, /\.blog-toolbar-group\s*\{\s*display: contents/);
    assert.match(css, /\.blog-toolbar select\s*\{[^}]*grid-column: span 2/);
    assert.match(css, /\.blog-editor-shell \.ql-editor\s*\{[^}]*35svh[^}]*height: auto[^}]*font-size: var\(--font-size-body\)/);
    assert.match(css, /@media \(min-width: 48rem\)[\s\S]*\.blog-toolbar\s*\{[^}]*display: flex/);
});

test('Quill hydrates saved formatting and sends Delta plus derived plain text via AJAX', async () => {
    const saved = { id: 'a'.repeat(32), version: 1, title: 'Titel', excerpt: '', body: 'Fett', bodyDelta: delta };
    const { browser, api } = fixture(async url => url.startsWith('/api/v1/posts/') ? { ...page(), post: saved } : page());
    await browser.load(hash);
    const quill = browser.blog.richText.quill;
    assert.deepEqual(quill.getContents(), delta); assert.equal(quill.historyClears, 1);
    assert.equal(quill.root.attributes.role, 'textbox'); assert.equal(quill.root.attributes['aria-multiline'], 'true');
    assert.equal(browser.dirty, false);
    quill.userContents({ ops: [{ insert: 'Link', attributes: { link: 'https://example.com' } }, { insert: '\n' }] });
    assert.equal(browser.dirty, true);
    api.request = async (url, form) => {
        const payload = JSON.parse(form.get('payload'));
        assert.equal(payload.body, 'Link'); assert.equal(payload.bodyDelta.ops[0].attributes.link, 'https://example.com');
        assert.equal(quill.enabled, false);
        return { ...page(), post: { ...saved, body: payload.body, bodyDelta: payload.bodyDelta, version: 2 } };
    };
    await browser.blog.save(); assert.equal(browser.dirty, false); assert.equal(quill.enabled, true);
});

test('legacy plain text survives Quill initialization; post switches clear undo history', async () => {
    const { browser } = fixture(async url => url.startsWith('/api/v1/posts/') ? { ...page(), post: { id: 'a'.repeat(32), version: 1, title: 'Alt', excerpt: '', body: 'Alter Text\n\nAbsatz' } } : page());
    await browser.load(hash);
    assert.equal(browser.blog.richText.payload().body, 'Alter Text\n\nAbsatz');
    await browser.load('#content/journal/blog/posts/new');
    assert.equal(browser.blog.richText.payload().body, ''); assert.equal(browser.blog.richText.quill.historyClears, 2);
});

test('server errors keep Quill formatting; readonly access disables the editing surface', async () => {
    const { browser, nodes, api } = fixture(async url => url.startsWith('/api/v1/posts/') ? { ...page(), post: { id: 'a'.repeat(32), version: 1, title: 'Text', excerpt: '', bodyDelta: delta } } : page());
    await browser.load(hash);
    api.request = async () => { throw Object.assign(new Error('Text prüfen'), { status: 422, fields: { body: 'Ungültiger Text' } }); };
    await browser.blog.save();
    assert.deepEqual(browser.blog.richText.quill.getContents(), delta);
    assert.equal(nodes['content-blog-body'].attributes['aria-invalid'], 'true');
    browser.blog.page.canEdit = false; browser.blog.access(false);
    assert.equal(browser.blog.richText.quill.enabled, false);
    assert.equal(nodes['content-blog-body'].attributes['aria-readonly'], 'true');
});
