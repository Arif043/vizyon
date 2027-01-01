import { test } from 'node:test';
import assert from 'node:assert/strict';
import { areas, applyAccess, renderArea } from '../public/assets/js/dashboard/areas.js';
import { fixture, detail } from './Feature/Content/ui-fixture.mjs';

test('dashboard tabs and unauthorized deep links follow server-confirmed permissions', () => {
    const links = Object.keys(areas).map(area => ({ dataset: { area }, setAttribute() {}, removeAttribute() {} }));
    const panels = Object.keys(areas).map(panel => ({ dataset: { panel } }));
    const title = {};
    const root = { dataset: {}, querySelector: () => title, querySelectorAll: selector => selector === '.cms-nav a' ? links : panels };
    globalThis.location = { hash: '#statistics' };
    globalThis.history = { replaceState(a, b, hash) { location.hash = hash; } };
    globalThis.document = { title: '' };
    applyAccess(root, { admin: true, permissions: { manageWebsite: true } });
    assert.equal(links.filter(link => !link.hidden).length, 8);
    for (const group of ['editor', 'moderator']) {
        location.hash = '#statistics';
        applyAccess(root, { admin: false, group, permissions: { manageWebsite: false } });
        assert.deepEqual(links.filter(link => !link.hidden).map(link => link.dataset.area), ['content', 'blogs']);
        assert.equal(location.hash, '#content');
        renderArea(root, 'users');
        assert.deepEqual(panels.filter(panel => !panel.hidden).map(panel => panel.dataset.panel), ['content']);
    }
    applyAccess(root, null);
    assert.equal(links.filter(link => !link.hidden).length, 0);
});

const page = canEditPosts => ({ ...detail('journal'), canEdit: false, canEditPosts, restricted: true,
    blog: { topic: 'journal', label: 'Journal', elements: {} } });

test('editors can open the post editor without receiving page-edit permissions', async () => {
    const { browser, nodes } = fixture(async () => page(true));
    await browser.load('#content/journal/blog/posts/new');
    assert.equal(browser.data.canEdit, false);
    assert.equal(browser.blog.page.canEdit, true);
    assert.equal(nodes['content-blog-create'].hidden, false);
    assert.equal(nodes['content-blog-fields'].disabled, false);
});

test('restricted page views hide page forms and section navigation', async () => {
    const { browser, nodes } = fixture(async () => page(true));
    await browser.load('#content/journal');
    assert.equal(nodes['content-form'].hidden, true);
    assert.equal(nodes['content-section-list'].hidden, true);
    assert.equal(nodes['content-posts'].hidden, false);
});

test('moderators navigate directly to comments and cannot change acceptance settings', async () => {
    const id = 'a'.repeat(32); let writes = 0;
    const { browser, nodes } = fixture(async (url, payload) => {
        if (payload) writes++;
        if (url.includes('/comments')) return { comments: [], total: 0, limit: 50, canConfigure: false, enabled: true };
        if (url.startsWith('/api/v1/posts/')) return { post: { id, title: 'Post' } };
        if (url.startsWith('/api/v1/posts?')) return { posts: [{ id, title: 'Post' }], total: 1, limit: 50 };
        return page(false);
    });
    await browser.load('#content/journal/blog');
    assert.equal(nodes['content-blog-posts'].children[0].children[0].href, `#content/journal/blog/posts/${id}/comments`);
    assert.equal(nodes['content-blog-create'].hidden, true);
    await browser.load(`#content/journal/blog/posts/${id}`);
    assert.equal(browser.hash, `#content/journal/blog/posts/${id}/comments`);
    assert.equal(nodes['content-blog-form'].hidden, true);
    assert.equal(nodes['content-comments-panel'].hidden, false);
    assert.equal(nodes['content-comments-settings'].hidden, true);
    await browser.blog.comments.saveSettings();
    assert.equal(writes, 0);
    await browser.load('#content/journal/blog/posts/new');
    assert.equal(nodes['content-error'].hidden, false);
    assert.equal(nodes['content-blog-form'].hidden, true);
});
