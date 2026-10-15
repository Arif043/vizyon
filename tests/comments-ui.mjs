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
const comment = () => ({ id: 'b'.repeat(32), authorName: 'Besucher', body: '<literal>', createdAt: '2026-10-15T12:00:00Z', version: 1, status: 'pending' });
const page = canEdit => ({ ...detail('journal'), canEdit, blog: { topic: 'garden', commentsEnabled: true, elements: {} } });
const post = () => ({ id, version: 1, body: 'Entwurf', elements: {}, commentCount: 1 });
const queue = comments => ({ enabled: true, schemaHash: 'hash', comments, total: comments.length, offset: 0, limit: 50 });

function publicFixture(request) {
    const state = fixture(async () => ({})); const original = state.root.querySelector;
    state.root.dataset.url = '/api/comments?locale=de-DE';
    state.root.querySelector = selector => original('#public-' + /"([^"]+)"/.exec(selector)[1]);
    const ui = new PublicComments(state.root, { request }); return { ...state, ui, get: name => state.root.querySelector(`[data-comment="${name}"]`) };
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
    await ui.submit(); ui.api.request = async (url, payload) => { assert.equal(payload, undefined); return queue([]); };
    await ui.retry(); assert.equal(get('body').value, 'Text');
});

test('moderators can manage comments despite read-only posts; moderation does not discard editor drafts', async () => {
    const { browser, nodes, api } = fixture(async url => url.includes('/comments') ? queue([comment()]) : url.includes('/blog/') ? { ...page(false), post: post() } : page(false));
    await browser.load(hash); await browser.blog.comments.load();
    assert.equal(nodes['content-blog-fields'].disabled, true); assert.equal(nodes['content-comments-panel'].hidden, false);
    let finish; let writes = 0;
    api.request = (url, payload) => {
        if (!payload) return Promise.resolve(queue([{ ...comment(), version: 2, status: 'approved' }]));
        writes++; assert.match(url, /\/approve\?locale=/); assert.deepEqual(payload, { version: 1, schemaHash: 'hash' });
        return new Promise(resolve => { finish = resolve; });
    };
    browser.dirty = true;
    const pending = browser.blog.comments.act(comment(), 'approve'); await browser.blog.comments.act(comment(), 'approve');
    assert.equal(writes, 1); assert.equal(browser.allowLeave(), false);
    finish({ comment: { ...comment(), version: 2, status: 'approved' } }); await pending;
    assert.equal(browser.dirty, true); assert.equal(nodes['content-comments-success'].hidden, false);
});

test('moderation conflicts reload only comments and disabled unused blogs do not load the feature', async () => {
    const { browser, nodes, api } = fixture(async url => url.includes('/comments') ? queue([comment()]) : url.includes('/blog/') ? { ...page(true), post: post() } : page(true));
    await browser.load(hash); await browser.blog.comments.load();
    api.request = async () => { throw Object.assign(new Error('Konflikt'), { status: 409 }); };
    await browser.blog.comments.act(comment(), 'approve'); assert.equal(nodes['content-comments-error'].hidden, false);
    api.request = async (url, payload) => { assert.equal(payload, undefined); return queue([]); };
    await browser.blog.comments.retry(); assert.equal(nodes['content-comments-empty'].hidden, false);
    let called = false; api.request = async () => { called = true; };
    browser.blog.comments.open({ ...page(true), blog: { commentsEnabled: false } }, { ...post(), commentCount: 0 });
    assert.equal(nodes['content-comments-panel'].hidden, true); assert.equal(called, false);
});

test('comment templates separate moderation from editor forms and keep visible labels and retry controls', async () => {
    const publicTemplate = await readFile(new URL('../templates/website/comments.php', import.meta.url), 'utf8');
    const adminTemplate = await readFile(new URL('../templates/dashboard/comments.php', import.meta.url), 'utf8');
    assert.match(publicTemplate, /label for="comment-authorName"/); assert.match(publicTemplate, /data-comment="retry"/);
    assert.match(adminTemplate, /content-comments-empty/); assert.match(adminTemplate, /content-comments-filter/);
    assert.doesNotMatch(publicTemplate + adminTemplate, /style=|innerHTML|<form[^>]*>.*<form/s);
});
