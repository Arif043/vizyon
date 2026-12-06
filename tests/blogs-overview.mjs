import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

class Node {
    constructor(name) { this.nodeName = name; this.children = []; this.dataset = {}; this.attributes = {}; this.hidden = false; this.textContent = ''; this.listeners = {}; }
    append(...nodes) { this.children.push(...nodes); }
    replaceChildren(...nodes) { this.children = nodes; }
    setAttribute(name, value) { this.attributes[name] = value; }
    addEventListener(type, listener) { this.listeners[type] = listener; }
    focus() { this.focused = true; }
}
globalThis.document = { createElement: name => new Node(name) };
const { BlogsOverview } = await import('../public/assets/js/dashboard/blogs.js');
const ids = ['context', 'loading', 'error', 'error-message', 'retry', 'empty', 'results', 'list', 'recent', 'recent-empty'];
function fixture(request) {
    const nodes = Object.fromEntries(ids.map(id => [id, new Node('div')]));
    for (const state of ['loading', 'error', 'empty', 'results', 'recent-empty']) nodes[state].hidden = true;
    const root = new Node('div'); root.querySelector = selector => nodes[selector.replace('#blogs-', '')];
    const requests = []; const api = { contentLocale: 'de-DE', request: async url => { requests.push(url); return request(url); } };
    return { overview: new BlogsOverview(root, api), nodes, root, requests };
}
const text = node => [node.textContent, ...node.children.map(text)].join(' ');
const blog = { pageKey: 'journal', pageLabel: 'Journal', path: '/journal', label: 'Gartenblog', topic: 'garden', canCreatePosts: true, total: 3, published: 2, updatedAt: '2026-12-04T10:00:00+00:00', pendingComments: 1 };

test('lists every blog with counts, actions and recent posts', async () => {
    const { overview, nodes, requests } = fixture(() => ({ locale: 'de-DE', blogs: [blog, { ...blog, pageKey: 'news', label: 'News', canCreatePosts: false, total: 0, published: 0, updatedAt: null, pendingComments: null }],
        recent: [{ id: 'a'.repeat(32), pageKey: 'journal', title: 'Rosen', status: 'draft', updatedAt: blog.updatedAt }, { id: 'b'.repeat(32), pageKey: 'news', title: 'Termine', status: 'published', updatedAt: blog.updatedAt }] }));
    await overview.load();
    assert.equal(requests[0], '/api/v1/blogs/overview?locale=de-DE');
    assert.equal(nodes.results.hidden, false); assert.equal(nodes.empty.hidden, true); assert.equal(nodes.loading.hidden, true);
    const [journal, news] = nodes.list.children;
    assert.equal(journal.children[0].children[0].children[0].href, '#content/journal/blog?from=blogs');
    assert.match(text(journal), /2 sichtbar.*1 ausgeblendet.*1 Kommentar wartet/);
    assert.equal(journal.children.at(-1).href, '#content/journal/blog/posts/new?from=blogs');
    assert.match(text(news), /Noch keine Beiträge/); assert.doesNotMatch(text(news), /Kommentar|sichtbar/);
    assert.equal(news.children.some(child => child.href?.endsWith('/posts/new')), false);
    assert.equal(nodes.recent.children[0].children[0].href, `#content/journal/blog/posts/${'a'.repeat(32)}?from=blogs`);
    assert.equal(nodes.recent.children[1].children[0].href, `#content/news/blog/posts/${'b'.repeat(32)}/comments?from=blogs`);
    assert.match(text(nodes.recent.children[0]), /Ausgeblendet.*Gartenblog/);
    assert.equal(nodes['recent-empty'].hidden, true); assert.equal(nodes.context.textContent, 'Inhaltssprache: de-DE');
});

test('shows the empty state and recovers from errors with retry', async () => {
    let fail = true;
    const { overview, nodes } = fixture(() => { if (fail) throw new Error('Netzwerkfehler'); return { locale: 'de-DE', blogs: [], recent: [] }; });
    await overview.load();
    assert.equal(nodes.error.hidden, false); assert.equal(nodes['error-message'].textContent, 'Netzwerkfehler'); assert.equal(nodes.error.focused, true);
    fail = false; await nodes.retry.listeners.click();
    assert.equal(nodes.error.hidden, true); assert.equal(nodes.empty.hidden, false); assert.equal(nodes.results.hidden, true);
});

test('stale responses are ignored after leaving the area', async () => {
    let resolve; const { overview, nodes } = fixture(() => new Promise(done => { resolve = done; }));
    const loading = overview.load(); overview.reset();
    resolve({ locale: 'de-DE', blogs: [blog], recent: [] }); await loading;
    assert.equal(nodes.results.hidden, true); assert.equal(nodes.list.children.length, 0);
});

test('editors without website rights may open the blogs and appointment areas', async () => {
    const source = await readFile(new URL('../public/assets/js/dashboard/areas.js', import.meta.url), 'utf8');
    const { editorAreas } = await import(`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`);
    assert.deepEqual(editorAreas, ['content', 'blogs', 'appointments']);
});

test('a revisit keeps the last overview visible while it refreshes', async () => {
    let resolve; const data = { locale: 'de-DE', blogs: [blog], recent: [] };
    const { overview, nodes } = fixture(() => resolve ? new Promise(done => { resolve = done; }) : data);
    await overview.load(); assert.equal(nodes.results.hidden, false);
    overview.reset(); resolve = () => {};
    const loading = overview.load();
    assert.equal(nodes.results.hidden, false); assert.equal(nodes.loading.hidden, true);
    resolve(data); await loading;
    assert.equal(nodes.results.hidden, false); assert.equal(nodes.loading.hidden, true);
    overview.clear(); assert.equal(nodes.results.hidden, true);
});
