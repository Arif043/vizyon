import { dialogs } from '../public/assets/js/dashboard/action-dialog.js';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fixture, detail } from './Feature/Content/ui-fixture.mjs';

const id = 'a'.repeat(32);
const hash = '#content/journal/blog/posts/' + id;
const page = () => ({ ...detail('journal'), blog: { topic: 'garden', label: 'Blog', elements: {} } });
const draft = () => ({ id, version: 1, body: 'Text', elements: {}, status: 'draft', hasUnpublishedChanges: false });

test('publication is confirmed, CSRF API uses versioned AJAX and prevents duplicate submissions', async () => {
    const { browser, api, nodes } = fixture(async url => url.startsWith('/api/v1/posts/') ? { ...page(), post: draft() } : page());
    await browser.load(hash);
    assert.equal(nodes['content-blog-publish'].hidden, false); assert.equal(nodes['content-blog-unpublish'].hidden, true);
    let calls = 0; let finish;
    api.request = (url, payload) => {
        calls++; assert.match(url, /\/publish\?pageKey=journal&locale=de-DE$/);
        assert.deepEqual(payload, { version: 1, schemaHash: 'hash' });
        return new Promise(resolve => { finish = resolve; });
    };
    dialogs.confirm = () => false; await browser.blog.publication(true); assert.equal(calls, 0);
    dialogs.confirm = () => true;
    const pending = browser.blog.publication(true); await browser.blog.publication(true);
    assert.equal(calls, 1); assert.equal(nodes['content-blog-publish'].disabled, true);
    assert.match(nodes['content-loading'].textContent, /Sichtbarkeit/);
    finish({ ...page(), post: { ...draft(), status: 'published', version: 2 } }); await pending;
    assert.equal(nodes['content-success'].textContent, 'Beitrag eingeblendet.');
    assert.equal(nodes['content-blog-unpublish'].hidden, false);
    assert.equal(nodes['content-blog-publish'].hidden, true);
    assert.equal(browser.blog.post.version, 2);
});

test('published posts never show an update-publication button, including newer drafts', async () => {
    const { browser, nodes } = fixture(async url => url.startsWith('/api/v1/posts/')
        ? { ...page(), post: { ...draft(), status: 'published', hasUnpublishedChanges: true } } : page());
    await browser.load(hash);
    assert.equal(nodes['content-blog-publish'].hidden, true);
    assert.equal(nodes['content-blog-save'].hidden, false);
    assert.equal(nodes['content-blog-unpublish'].hidden, false);
    browser.blog.access(true); browser.blog.access(false);
    assert.equal(nodes['content-blog-publish'].hidden, true);
});

test('unsaved edits cannot be published and publication errors preserve text and expose retry/conflicts', async () => {
    const { browser, api, nodes } = fixture(async url => url.startsWith('/api/v1/posts/') ? { ...page(), post: draft() } : page());
    await browser.load(hash); browser.dirty = true;
    let calls = 0; api.request = async () => { calls++; };
    await browser.blog.publication(true);
    assert.equal(calls, 0); assert.match(nodes['content-error-message'].textContent, /zuerst speichern/);
    browser.dirty = false;
    api.request = async () => { throw Object.assign(new Error('Pflichtfeld fehlt'), { status: 422, fields: { body: 'Text ergänzen' } }); };
    await browser.blog.publication(true);
    assert.equal(nodes['content-blog-body'].attributes['aria-invalid'], 'true');
    assert.equal(browser.blog.richText.payload().body, 'Text');
    api.request = async () => { throw new Error('Verbindung fehlt'); };
    await browser.blog.publication(true); assert.equal(nodes['content-retry'].hidden, false);
    api.request = async () => { throw Object.assign(new Error('Versionskonflikt'), { status: 409 }); };
    await browser.blog.publication(true); assert.equal(nodes['content-reload'].hidden, false);
});

test('withdrawal retains local unsaved text; readonly users cannot publish', async () => {
    const published = { ...draft(), status: 'published', version: 2 };
    const { browser, api, nodes } = fixture(async url => url.startsWith('/api/v1/posts/') ? { ...page(), post: published } : page());
    await browser.load(hash);
    browser.blog.richText.quill.userContents({ ops: [{ insert: 'Privat\n' }] });
    api.request = async url => { assert.match(url, /\/unpublish\?/); return { ...page(), post: { ...draft(), version: 3 } }; };
    await browser.blog.publication(false);
    assert.equal(browser.blog.richText.payload().body, 'Privat'); assert.equal(browser.dirty, true);
    assert.equal(nodes['content-blog-unpublish'].hidden, true);
    assert.equal(nodes['content-blog-publish'].hidden, false);
    browser.blog.page.canEdit = false; browser.blog.access(false);
    api.request = async () => { throw new Error('Must not be called'); };
    await browser.blog.publication(true); assert.equal(nodes['content-blog-publish'].hidden, true);
});
