import { dialogs } from '../public/assets/js/dashboard/action-dialog.js';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fixture, detail, contentRoute } from './Feature/Content/ui-fixture.mjs';

const hash = '#content/journal/blog';
const id = 'a'.repeat(32);
const definitions = { title: { type: 'text', label: 'Titel', order: 0 }, excerpt: { type: 'text', label: 'Teaser', order: 1 } };
const page = () => ({ ...detail('journal'), blog: { topic: 'garden', label: 'Gartenblog', elements: definitions } });
const post = () => ({ id, version: 1, title: 'Gartenpflege', elements: { title: 'Gartenpflege', excerpt: 'Einleitung' }, body: 'Text' });
const listing = posts => ({ ...page(), posts, total: posts.length, offset: 0, limit: 50 });

test('blog overview shows its name only in the heading and restores deeper navigation', async () => {
    const data = { ...page(), label: 'Gartenjournal', blog: { ...page().blog, label: 'Gartenjournal' } };
    const { browser, nodes } = fixture(async url => url.startsWith('/api/v1/posts?') ? listing([]) : data);
    await browser.load(hash);
    assert.equal(nodes['content-blog-heading'].textContent, 'Gartenjournal');
    assert.equal(nodes['content-blog-context'].textContent, 'Inhaltssprache: de-DE');
    assert.equal(nodes['content-page-back'].hidden, true); assert.equal(nodes['content-current'].hidden, true);
    assert.equal(nodes['content-breadcrumb'].hidden, false);
    await browser.load(hash + '/posts/new');
    assert.equal(nodes['content-breadcrumb'].hidden, true);
    assert.equal(nodes['content-blog-origin'].href, hash); assert.equal(nodes['content-blog-origin-label'].textContent, 'Gartenjournal');
    await browser.load(hash);
    assert.equal(nodes['content-breadcrumb'].hidden, false);
    assert.equal(nodes['content-page-back'].hidden, true); assert.equal(nodes['content-current'].hidden, true);
});

test('blog has independent deep links and its own area below sections', async () => {
    assert.deepEqual(contentRoute(hash + '/posts/' + id), { key: 'journal', section: '', blog: true, post: id });
    assert.deepEqual(contentRoute(hash + '/posts/new'), { key: 'journal', section: '', blog: true, post: 'new' });
    assert.deepEqual(contentRoute(hash + '/posts/' + id + '/comments'), { key: 'journal', section: '', blog: true, post: id, comments: true });
    assert.deepEqual(contentRoute(hash + '/posts/new/comments'), { key: '', section: '' });
    assert.deepEqual(contentRoute('#content/journal/sections/hero/posts/new'), { key: '', section: '' });
    assert.deepEqual(contentRoute(hash + '/posts/../evil'), { key: '', section: '' });
    const { browser, nodes } = fixture(async () => page());
    await browser.load('#content/journal');
    const link = nodes['content-blog-open'];
    assert.equal(link.href, hash); assert.match(link.textContent, /Gartenblog/);
    assert.equal(nodes['content-sections'].children.length, 0);
    assert.equal(nodes['content-posts'].hidden, false); assert.equal(nodes['content-sections-empty'].hidden, false);
});

test('blog list exposes loading, empty CTA, success and retry without page reloads', async () => {
    let finish;
    const { browser, nodes, api } = fixture(async url => url.endsWith('/journal?locale=de-DE') ? page() : new Promise(resolve => { finish = resolve; }));
    const pending = browser.load(hash); await Promise.resolve(); await Promise.resolve();
    assert.equal(nodes['content-loading'].hidden, false);
    finish(listing([])); await pending;
    assert.equal(nodes['content-blog'].hidden, false); assert.equal(nodes['content-blog-empty'].hidden, false);
    assert.equal(nodes['content-blog-create'].href, hash + '/posts/new');
    api.request = async url => url.startsWith('/api/v1/posts?') ? listing([{ ...post(), title: '<literal>' }]) : page();
    await browser.load(hash, true);
    assert.equal(nodes['content-blog-posts'].children[0].children[0].textContent, '<literal> · Ausgeblendet');
    assert.equal(nodes['content-blog-posts'].children[0].children.length, 2, 'Posts without waiting comments show no hint.');
    api.request = async url => url.startsWith('/api/v1/posts?') ? listing([{ ...post(), title: 'Rosen', pendingComments: 2 }]) : page();
    await browser.load(hash, true);
    const [, waiting, comments] = nodes['content-blog-posts'].children[0].children;
    assert.equal(waiting.textContent, '2 Kommentare warten'); assert.equal(waiting.dataset.status, 'scheduled');
    assert.equal(comments.getAttribute('aria-label'), 'Kommentare zu Rosen, 2 Kommentare warten auf Freigabe');
    api.request = async () => { throw new Error('Verbindung fehlt'); }; await browser.load(hash, true);
    assert.equal(nodes['content-error'].hidden, false); assert.equal(nodes['content-retry'].hidden, false);
});

test('blog navigation retains legacy links without hijacking an actual section named blog', async () => {
    const { browser, nodes, api } = fixture(async url => url.startsWith('/api/v1/posts?') ? listing([]) : page());
    await browser.load('#content/journal/sections/blog');
    assert.equal(browser.hash, hash); assert.equal(location.hash, hash);
    assert.equal(browser.data.blogView, true); assert.equal(browser.data.sectionKey, undefined);
    const both = { ...page(), sections: [{ key: 'blog', label: 'Normaler Abschnitt', elements: [], definitions: {}, values: {} }] };
    api.request = async () => both;
    await browser.load('#content/journal/sections/blog', true);
    assert.equal(nodes['content-section'].hidden, false); assert.equal(nodes['content-blog'].hidden, true);
    assert.equal(browser.data.sectionKey, 'blog'); assert.equal(browser.data.blogView, undefined);
    await browser.load('#content/journal', true);
    assert.equal(nodes['content-sections'].children.length, 1); assert.equal(nodes['content-posts'].hidden, false);
    api.request = async () => ({ ...detail('home') }); await browser.load('#content/home', true);
    assert.equal(nodes['content-posts'].hidden, true);
});

test('new posts save with AJAX, receive a stable deep link and block duplicate submits', async () => {
    const { browser, nodes, api } = fixture(async () => page());
    await browser.load(hash + '/posts/new');
    browser.blog.elements.state.title.value = 'Neuer Titel'; browser.blog.richText.quill.userContents({ ops: [{ insert: 'Text\n' }] });
    browser.dirty = true;
    let finish; let calls = 0;
    api.request = (url, form) => {
        const payload = JSON.parse(form.get('payload'));
        calls++; assert.match(url, /posts\?pageKey=journal&locale=de-DE$/); assert.equal(payload.elements.title, 'Neuer Titel'); assert.equal(payload.version, 0);
        return new Promise(resolve => { finish = resolve; });
    };
    const pending = browser.blog.save(); await browser.blog.save();
    assert.equal(calls, 1); assert.equal(await browser.allowLeave(), false); assert.equal(nodes['content-blog-fields'].disabled, true);
    finish({ ...page(), post: { ...post(), title: 'Neuer Titel' } }); await pending;
    assert.equal(browser.dirty, false); assert.equal(nodes['content-success'].hidden, false);
    assert.equal(location.hash, hash + '/posts/' + id); assert.equal(nodes['content-blog-delete'].hidden, false);
});

test('post field errors and stale versions preserve text, show linked errors and require deliberate reload', async () => {
    const { browser, nodes, api } = fixture(async url => url.startsWith('/api/v1/posts/') ? { ...page(), post: post() } : page());
    await browser.load(hash + '/posts/' + id); browser.blog.elements.state.title.value = 'Mein Entwurf'; browser.dirty = true;
    api.request = async () => { throw Object.assign(new Error('Titel prüfen'), { status: 422, fields: { 'elements.title': 'Ungültiger Titel' } }); };
    await browser.blog.save();
    assert.equal(browser.blog.elements.state.title.value, 'Mein Entwurf'); assert.equal(browser.dirty, true);
    assert.equal(browser.blog.elements.controls.get('elements.title').input.attributes['aria-invalid'], 'true');
    assert.equal(nodes['content-blog-element-errors'].children.length, 1); assert.equal(nodes['content-title-dialog'].open, undefined);
    api.request = async () => { throw Object.assign(new Error('Veraltete Version'), { status: 409 }); }; await browser.blog.save();
    assert.equal(nodes['content-reload'].hidden, false); assert.equal(nodes['content-retry'].hidden, true);
});

test('deletion requires confirmation, carries version tokens and returns to the blog list', async () => {
    const { browser, nodes, api } = fixture(async url => url.startsWith('/api/v1/posts/') ? { ...page(), post: post() } : page());
    await browser.load(hash + '/posts/' + id);
    let deletes = 0;
    api.request = async (url, payload) => {
        if (payload) { deletes++; assert.match(url, /\/delete\?pageKey=journal&locale=/); assert.equal(payload.version, 1); return { ...page(), post: null }; }
        return url.startsWith('/api/v1/posts?') ? listing([]) : page();
    };
    dialogs.confirm = () => false; await browser.blog.save(true); assert.equal(deletes, 0);
    dialogs.confirm = () => true; await browser.blog.save(true);
    assert.equal(deletes, 1); assert.equal(location.hash, hash); assert.equal(nodes['content-blog-empty'].hidden, false);
});

test('readonly editors cannot write and late blog responses cannot replace a suspended panel', async () => {
    const readonly = { ...page(), canEdit: false };
    const { browser, nodes } = fixture(async () => readonly);
    await browser.load(hash + '/posts/new');
    assert.equal(nodes['content-blog-fields'].disabled, true); assert.equal(nodes['content-blog-save'].hidden, true);
    await browser.blog.save(); assert.equal(browser.saving, false);
    let finish;
    browser.api.request = async url => url.startsWith('/api/v1/posts?') ? new Promise(resolve => { finish = resolve; }) : page();
    const pending = browser.load(hash); await Promise.resolve(); await Promise.resolve();
    browser.suspend(); finish(listing([post()])); await pending;
    // The held editor stays as it was: the late list never renders into the suspended panel.
    assert.equal(nodes['content-blog-list'].hidden, true); assert.equal(nodes['content-blog-form'].hidden, false);
    assert.equal(nodes['content-blog-posts']?.children.length ?? 0, 0);
});

test('blog list keeps the page list and points back to where it was opened', async () => {
    const { browser, nodes } = fixture(async url => url.startsWith('/api/v1/posts?') ? listing([{ id, title: 'Rosen', status: 'draft' }]) : { ...page(), label: 'Journal' });
    browser.view.prepare('journal', '', true, true); assert.equal(nodes['content-split'].dataset.view, 'detail');
    browser.view.prepare('journal', '', true, true, 'new'); assert.equal(nodes['content-split'].dataset.view, 'focus');
    browser.view.prepare('journal', '', true, true, '', 'blogs'); assert.equal(nodes['content-split'].dataset.view, 'focus');
    assert.equal(nodes['content-breadcrumb'].hidden, true);
    browser.view.prepare('journal', '', true, true); assert.equal(nodes['content-breadcrumb'].hidden, false);
    await browser.load(hash);
    assert.equal(nodes['content-blog-origin'].hidden, false);
    assert.equal(nodes['content-blog-origin'].href, '#content/journal');
    assert.equal(nodes['content-blog-origin-label'].textContent, 'Journal');
    assert.equal(nodes['content-blog-origin'].dataset.contentPage, 'journal');
    await browser.load(hash + '?from=blogs');
    assert.equal(nodes['content-blog-origin'].href, '#blogs');
    assert.equal(nodes['content-blog-origin-label'].textContent, 'Blogs');
    assert.equal(nodes['content-blog-origin'].dataset.area, 'blogs');
    assert.equal(nodes['content-blog-origin'].dataset.contentPage, undefined);
    assert.equal(nodes['content-blog-create'].href, hash + '/posts/new?from=blogs');
    assert.equal(nodes['content-blog-posts'].children[0].children[0].href, `${hash}/posts/${id}?from=blogs`);
    assert.equal(nodes['content-blog-posts'].children[0].children[1].href, `${hash}/posts/${id}/comments?from=blogs`);
    await browser.load(hash + '/posts/new?from=blogs');
    assert.equal(nodes['content-blog-origin'].hidden, false);
    assert.equal(nodes['content-blog-origin'].href, hash + '?from=blogs');
    assert.equal(nodes['content-blog-origin'].dataset.contentPage, 'journal');
    assert.deepEqual(contentRoute(hash + '?from=blogs'), { key: 'journal', section: '', blog: true, from: 'blogs' });
    assert.deepEqual(contentRoute('#content/journal?from=blogs'), { key: 'journal', section: '' });
});

test('a fast switch keeps the old view and shows no loading notice', async () => {
    let release; const { browser, nodes } = fixture(async url => {
        if (url.startsWith('/api/v1/posts/')) { await new Promise(done => { release = done; }); return { ...page(), post: post() }; }
        return url.startsWith('/api/v1/posts?') ? listing([]) : page();
    });
    await browser.load(hash);
    const { ContentBrowser } = await import('../public/assets/js/dashboard/content.js'); ContentBrowser.loadingDelay = 300;
    const loading = browser.load(hash + '/posts/' + id);
    await new Promise(done => setTimeout(done, 10));
    assert.equal(nodes['content-blog'].hidden, false); assert.equal(nodes['content-blog-list'].hidden, false);
    assert.equal(nodes['content-loading'].hidden, true); assert.equal(nodes['content-split'].inert, true);
    release(); await loading;
    assert.equal(nodes['content-blog-form'].hidden, false); assert.equal(nodes['content-blog-list'].hidden, true);
    assert.equal(nodes['content-loading'].hidden, true); assert.equal(nodes['content-split'].inert, false);
});

test('deeper views slide in from the right, going back slides in from the left', async () => {
    const { browser, nodes } = fixture(async url => url.startsWith('/api/v1/posts/') ? { ...page(), post: post() } : url.startsWith('/api/v1/posts?') ? listing([]) : page());
    await browser.load('#content/journal');
    assert.equal(nodes['content-detail'].attributes['data-push'], '');
    await browser.load(hash);
    assert.equal(nodes['content-blog'].attributes['data-push'], '');
    delete nodes['content-blog'].attributes['data-push'];
    await browser.load(hash + '/posts/' + id);
    assert.equal(nodes['content-blog'].attributes['data-push'], '');
    delete nodes['content-blog'].attributes['data-push'];
    await browser.load(hash);
    assert.equal(nodes['content-blog'].attributes['data-push'], 'back');
    await browser.load('#content/journal');
    assert.equal(nodes['content-detail'].attributes['data-push'], 'back');
    delete nodes['content-detail'].attributes['data-push']; await browser.load('#content/journal', true);
    assert.equal(nodes['content-detail'].attributes['data-push'], undefined);
    browser.suspend(); await browser.load(hash + '?from=blogs');
    assert.equal(nodes['content-blog'].attributes['data-push'], '');
});

test('entering Inhalt from Blogs reveals the panel only once the blog is ready', async () => {
    let release; const { browser, nodes } = fixture(async url => {
        if (url.startsWith('/api/v1/posts?')) { await new Promise(done => { release = done; }); return listing([]); }
        return page();
    });
    await browser.load('#content/journal'); browser.suspend();
    const { ContentBrowser } = await import('../public/assets/js/dashboard/content.js'); ContentBrowser.loadingDelay = 300;
    let revealed = 0; const loading = browser.load(hash + '?from=blogs', false, () => { revealed++; });
    await new Promise(done => setTimeout(done, 10));
    assert.equal(revealed, 0, 'The previous area stays on screen while the blog loads.');
    release(); await loading;
    assert.equal(revealed, 1); assert.equal(nodes['content-blog'].hidden, false); assert.equal(nodes['content-detail'].hidden, true);
    ContentBrowser.loadingDelay = 0;
});

test('a slow entry reveals the panel with its loading notice instead of the old view', async () => {
    let release; const { browser, nodes } = fixture(async url => {
        if (url.startsWith('/api/v1/posts?')) { await new Promise(done => { release = done; }); return listing([]); }
        return page();
    });
    await browser.load('#content/journal'); browser.suspend();
    const { ContentBrowser } = await import('../public/assets/js/dashboard/content.js'); ContentBrowser.loadingDelay = 5;
    let revealed = 0; const loading = browser.load(hash + '?from=blogs', false, () => { revealed++; });
    await new Promise(done => setTimeout(done, 30));
    assert.equal(revealed, 1); assert.equal(nodes['content-detail'].hidden, true); assert.equal(nodes['content-loading'].hidden, false);
    release(); await loading; assert.equal(revealed, 1);
    ContentBrowser.loadingDelay = 0;
});
