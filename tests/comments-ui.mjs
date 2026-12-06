import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { fixture, detail } from './Feature/Content/ui-fixture.mjs';

const base = new URL('../public/assets/js/', import.meta.url);
async function inline(file) {
    const url = new URL(file, base); let source = await readFile(url, 'utf8');
    for (const match of [...source.matchAll(/from '(\.{1,2}\/[^']+)'/g)]) source = source.replace(`'${match[1]}'`, JSON.stringify(await inline(new URL(match[1], url))));
    return `data:text/javascript;base64,${Buffer.from(source).toString('base64')}`;
}
const { PublicComments } = await import(await inline('comments/public.js'));
const id = 'a'.repeat(32); const hash = '#content/journal/blog/posts/' + id;
const commentsHash = hash + '/comments';
const comment = () => ({ id: 'b'.repeat(32), authorName: 'Besucher', body: '<literal>', createdAt: '2026-10-15T12:00:00Z', version: 1, status: 'pending' });
const page = canEdit => ({ ...detail('journal'), canEdit, blog: { topic: 'garden', elements: {} } });
const post = () => ({ id, version: 1, body: 'Entwurf', elements: {}, commentCount: 1 });
const queue = comments => ({ enabled: true, schemaHash: 'hash', comments, total: comments.length, offset: 0, limit: 50 });

function publicFixture(request) {
    const state = fixture(async () => ({})); const original = state.root.querySelector;
    state.root.dataset.url = '/api/comments?locale=de-DE';
    state.root.querySelector = selector => original('#public-' + /"([^"]+)"/.exec(selector)[1]);
    const ui = new PublicComments(state.root, { request, csrfToken: 'token' }); return { ...state, ui, get: name => state.root.querySelector(`[data-comment="${name}"]`) };
}

test('public comments expose loading, empty, success and disabled states without HTML injection', async () => {
    let finish; const { ui, get } = publicFixture(() => new Promise(resolve => { finish = resolve; }));
    const loading = ui.load(); assert.equal(get('loading').hidden, false); assert.equal(get('fields').disabled, true);
    finish({ ...queue([]), enabled: true }); await loading;
    assert.equal(get('empty').hidden, false); assert.equal(get('fields').disabled, false);
    ui.api.request = async () => queue([comment()]); await ui.load();
    const article = get('list').children[0].children[0];
    assert.equal(article.children[1].textContent, '<literal>'); assert.equal(article.children[1].innerHTML, undefined);
    ui.api.request = async () => ({ ...queue([]), enabled: false }); await ui.load();
    assert.equal(get('form').hidden, true); assert.equal(get('disabled').hidden, false); assert.equal(get('fields').disabled, true);
});

test('visitor submission preserves errors, retries with the same identity and does not publicly append pending text', async () => {
    const { ui, get } = publicFixture(async () => queue([])); await ui.load();
    get('authorName').value = 'Besucher'; get('body').value = 'Mein Entwurf';
    const identities = []; let finish;
    ui.api.request = (url, payload) => { identities.push(payload.requestId); return new Promise((resolve, reject) => { finish = { resolve, reject }; }); };
    const submission = ui.submit(); await ui.submit(); assert.equal(identities.length, 1);
    finish.reject(new Error('Verbindung fehlt')); await submission;
    assert.equal(get('body').value, 'Mein Entwurf'); assert.equal(get('error').hidden, false);
    const retry = ui.retry(); finish.resolve({ submitted: true }); await retry;
    assert.equal(identities[0], identities[1]); assert.equal(get('success').hidden, false);
    assert.equal(get('body').value, ''); assert.equal(get('list').children.length, 0);
    assert.equal(get('authorName').value, 'Besucher');
    get('body').value = ''; await ui.submit(); assert.equal(get('body').attributes['aria-invalid'], 'true');
    assert.equal(get('success').hidden, true);
});

test('server field errors retain visitor input and CSRF failures offer a token-refresh retry', async () => {
    const { ui, get } = publicFixture(async () => queue([])); await ui.load();
    get('authorName').value = 'Besucher'; get('body').value = 'Text';
    ui.api.request = async () => { throw Object.assign(new Error('Text prüfen'), { status: 422, fields: { body: 'Kein HTML' } }); };
    await ui.submit(); assert.equal(get('body-error').textContent, 'Kein HTML'); assert.equal(get('body').value, 'Text');
    assert.equal(get('errors').children.length, 1);
    ui.api.request = async () => { throw Object.assign(new Error('Token abgelaufen'), { code: 'invalid_csrf_token' }); };
    await ui.submit(); assert.equal(ui.api.csrfToken, '');
    const calls = [];
    ui.api.request = async (url, payload) => { calls.push([url, payload]); return payload ? { submitted: true, published: false } : { csrfToken: 'fresh' }; };
    await ui.retry();
    assert.match(calls[0][0], /\/comments\/token\?/); assert.equal(calls[0][1], undefined);
    assert.equal(calls[1][1].body, 'Text'); assert.equal(get('success').hidden, false);
});

test('moderators manage comments in a dedicated view without loading the editor', async () => {
    const { browser, nodes, api } = fixture(async url => url.includes('/comments') ? queue([comment()]) : url.startsWith('/api/v1/posts/') ? { ...page(false), post: post() } : page(false));
    await browser.load(commentsHash);
    assert.equal(nodes['content-blog-form'].hidden, true); assert.equal(nodes['content-comments-panel'].hidden, false);
    assert.equal(nodes['content-blog-list'].hidden, true); assert.equal(nodes['content-blog-draft-hint'].hidden, true);
    assert.equal(nodes['content-blog-origin'].href, '#content/journal/blog'); assert.equal(nodes['content-blog-origin'].hidden, false);
    assert.equal(browser.hash, commentsHash);
    let finish; let writes = 0;
    api.request = (url, payload) => {
        if (!payload) return Promise.resolve(queue([{ ...comment(), version: 2, status: 'approved' }]));
        writes++; assert.match(url, /\/approve\?pageKey=journal&locale=/); assert.deepEqual(payload, { version: 1, schemaHash: 'hash' });
        return new Promise(resolve => { finish = resolve; });
    };
    browser.dirty = true;
    const pending = browser.blog.comments.act(comment(), 'approve'); await browser.blog.comments.act(comment(), 'approve');
    assert.equal(writes, 1); assert.equal(await browser.allowLeave(), false);
    finish({ comment: { ...comment(), version: 2, status: 'approved' } }); await pending;
    assert.equal(browser.dirty, true); assert.equal(nodes['content-comments-success'].hidden, false);
});

test('moderation conflicts retry only comments and disabled blogs retain their moderation view', async () => {
    const { browser, nodes, api } = fixture(async url => url.includes('/comments') ? queue([comment()]) : url.startsWith('/api/v1/posts/') ? { ...page(true), post: post() } : page(true));
    await browser.load(commentsHash);
    api.request = async () => { throw Object.assign(new Error('Konflikt'), { status: 409 }); };
    await browser.blog.comments.act(comment(), 'approve'); assert.equal(nodes['content-comments-error'].hidden, false);
    api.request = async (url, payload) => { assert.equal(payload, undefined); return queue([]); };
    await browser.blog.comments.retry(); assert.equal(nodes['content-comments-empty'].hidden, false);
    api.request = async () => ({ ...queue([]), enabled: false });
    await browser.blog.comments.open(page(true), { ...post(), commentCount: 0 });
    assert.equal(nodes['content-comments-panel'].hidden, false); assert.equal(nodes['content-comments-disabled'].hidden, false);
});

test('post rows expose separate comment links and editors never request or show comments', async () => {
    const calls = [];
    const { browser, nodes } = fixture(async url => {
        calls.push(url);
        if (url.includes('/comments')) return queue([]);
        if (url.startsWith('/api/v1/posts/')) return { ...page(true), post: post() };
        if (url.startsWith('/api/v1/posts?')) return { posts: [{ ...post(), title: '<Test>', status: 'published' }], total: 1, limit: 50 };
        return page(true);
    });
    await browser.load('#content/journal/blog');
    const row = nodes['content-blog-posts'].children[0];
    assert.equal(row.children.length, 2); assert.equal(row.children[1].href, commentsHash);
    assert.equal(row.children[1].textContent, 'Kommentare');
    await browser.load(commentsHash);
    assert.equal(nodes['content-comments-panel'].hidden, false);
    const commentCalls = calls.filter(url => url.includes('/comments')).length;
    await browser.load(hash);
    assert.equal(nodes['content-comments-panel'].hidden, true); assert.equal(nodes['content-blog-form'].hidden, false);
    assert.equal(calls.filter(url => url.includes('/comments')).length, commentCalls);
});

test('comment navigation exposes loading, error, retry and empty states and ignores late responses', async () => {
    let finish;
    const { browser, nodes, api } = fixture(async url => url.includes('/comments')
        ? new Promise(resolve => { finish = resolve; }) : url.startsWith('/api/v1/posts/') ? { ...page(false), post: post() } : page(false));
    const loading = browser.load(commentsHash);
    await Promise.resolve(); await Promise.resolve(); await Promise.resolve();
    assert.equal(nodes['content-comments-loading'].hidden, false);
    finish(queue([])); await loading;
    assert.equal(nodes['content-comments-empty'].hidden, false);
    api.request = async () => { throw new Error('Verbindung fehlt'); };
    await browser.blog.comments.load();
    assert.equal(nodes['content-comments-error'].hidden, false);
    api.request = async () => queue([]); await browser.blog.comments.retry();
    assert.equal(nodes['content-comments-error'].hidden, true);
    api.request = () => new Promise(resolve => { finish = resolve; });
    const pending = browser.blog.comments.load();
    api.request = async () => page(false); await browser.load('#content/journal');
    finish(queue([comment()])); await pending;
    assert.equal(nodes['content-comments-panel'].hidden, true);
    assert.equal(nodes['content-comments-list'].children.length, 0);
});

test('comment templates separate moderation from editor forms and keep visible labels and retry controls', async () => {
    const publicTemplate = await readFile(new URL('../templates/website/comments.php', import.meta.url), 'utf8');
    const adminTemplate = await readFile(new URL('../templates/dashboard/comments.php', import.meta.url), 'utf8');
    assert.match(publicTemplate, /label for="comment-authorName"/); assert.match(publicTemplate, /data-comment="retry"/);
    assert.match(adminTemplate, /content-comments-empty/); assert.match(adminTemplate, /content-comments-filter/);
    for (const template of [publicTemplate, adminTemplate]) {
        assert.doesNotMatch(template, /style=|innerHTML|<form\b[^>]*>(?:(?!<\/form>)[\s\S])*<form\b/);
    }
});

test('per-post comment policy saves by AJAX, protects navigation and preserves choices on errors', async () => {
    const response = { ...queue([]), commentMode: 'moderated', postVersion: 7 };
    const { browser, nodes, api } = fixture(async url => url.includes('/comments') ? response : url.startsWith('/api/v1/posts/') ? { ...page(false), post: post() } : page(false));
    await browser.load(commentsHash);
    assert.equal(nodes['content-comments-mode'].value, 'moderated'); assert.equal(nodes['content-comments-mode'].disabled, false);
    nodes['content-comments-mode'].value = 'direct'; nodes['content-comments-mode'].events.change();
    let finish; let calls = 0;
    api.request = (url, payload) => {
        calls++; assert.match(url, /\/comments\/settings\?pageKey=journal&locale=de-DE/);
        assert.deepEqual(payload, { commentMode: 'direct', version: 7, schemaHash: 'hash' });
        return new Promise(resolve => { finish = resolve; });
    };
    const saving = browser.blog.comments.saveSettings(); await browser.blog.comments.saveSettings();
    assert.equal(calls, 1); assert.equal(await browser.allowLeave(), false); assert.equal(nodes['content-comments-mode'].disabled, true);
    finish({ ...response, commentMode: 'direct', postVersion: 8 }); await saving;
    assert.equal(browser.dirty, false); assert.equal(nodes['content-comments-success'].hidden, false);
    nodes['content-comments-mode'].value = 'disabled'; nodes['content-comments-mode'].events.change();
    api.request = async () => { throw Object.assign(new Error('Konflikt'), { status: 409 }); };
    await browser.blog.comments.saveSettings();
    assert.equal(nodes['content-comments-error'].hidden, false); assert.equal(nodes['content-comments-mode'].value, 'disabled');
    assert.equal(browser.dirty, true);
    api.request = async () => ({ ...response, enabled: false, postVersion: 9 });
    await browser.blog.comments.retry();
    assert.equal(nodes['content-comments-mode'].value, 'disabled'); assert.doesNotMatch(nodes['content-comments-disabled'].textContent, /Config/);
});

test('direct visitor comments explain immediate publication, refresh the list and confirm success', async () => {
    const { ui, get } = publicFixture(async () => ({ ...queue([]), moderationRequired: false })); await ui.load();
    assert.match(get('help').textContent, /direkt öffentlich/);
    get('authorName').value = 'Besucher'; get('body').value = 'Direkt sichtbar';
    ui.api.request = async (url, payload) => payload ? { submitted: true, published: true } : { ...queue([comment()]), moderationRequired: false };
    await ui.submit();
    assert.match(get('success').textContent, /wurde veröffentlicht/); assert.equal(get('success').hidden, false);
    assert.equal(get('list').children.length, 1); assert.equal(get('body').value, '');
});
