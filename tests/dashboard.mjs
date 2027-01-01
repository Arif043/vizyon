import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const source = await readFile(new URL('../public/assets/js/dashboard/areas.js', import.meta.url), 'utf8');
const { areas, areaFromHash, renderArea } = await import(`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`);

test('all nine areas have stable deep links and removed settings fall back safely', () => {
    assert.equal(Object.keys(areas).length, 9);
    assert.equal(areas.appointments, 'Termine');
    assert.equal(areas.funnels, 'Funnels');
    assert.equal(areaFromHash('#downloads/new'), 'funnels');
    assert.equal(areas.blogs, 'Blogs');
    assert.equal(areas.emails, 'E-Mails');
    assert.equal(Object.hasOwn(areas, 'settings'), false);
    assert.equal(areaFromHash('#settings'), 'general');
    for (const key of Object.keys(areas)) assert.equal(areaFromHash(`#${key}`), key);
    assert.equal(areas.content, 'Inhalt');
    assert.equal(areaFromHash('#pages'), 'content');
    assert.equal(areaFromHash('#content/home'), 'content');
    for (const hash of ['', '#missing', '#toString', '#__proto__']) assert.equal(areaFromHash(hash), 'general');
});

test('robots belongs to general and the settings panel and navigation entry are removed', async () => {
    const general = await readFile(new URL('../templates/dashboard/general.php', import.meta.url), 'utf8');
    const panels = await readFile(new URL('../templates/dashboard/panels.php', import.meta.url), 'utf8');
    const index = await readFile(new URL('../templates/dashboard/index.php', import.meta.url), 'utf8');
    assert.match(general, /require __DIR__ \. '\/robots\.php'/);
    assert.doesNotMatch(panels, /data-panel="settings"|\/robots\.php/);
    assert.doesNotMatch(index, /'settings'\s*=>/);
});

test('navigation updates the visible panel, title, active link and keyboard focus', () => {
    const elements = { '#area-title': { focus() { this.focused = true; } } };
    const panels = Object.keys(areas).map(key => ({ dataset: { panel: key } }));
    const links = Object.keys(areas).map(key => ({ dataset: { area: key },
        setAttribute(name, value) { this[name] = value; }, removeAttribute(name) { delete this[name]; } }));
    const root = { querySelector: key => elements[key], querySelectorAll: key => key === '[data-panel]' ? panels : links };
    globalThis.document = { title: '' };
    renderArea(root, 'users', true);
    assert.deepEqual(panels.filter(panel => !panel.hidden).map(panel => panel.dataset.panel), ['users']);
    assert.deepEqual(links.filter(link => link['aria-current']).map(link => link.dataset.area), ['users']);
    assert.equal(elements['#area-title'].focused, true);
    assert.equal(document.title, 'Benutzer und Gruppen · Vizyon CMS');
    renderArea(root, 'general');
    assert.equal(panels.filter(panel => !panel.hidden).length, 1);
    delete globalThis.document;
});

test('a blog opened from the overview stays under Blogs in the navigation', async () => {
    const { navArea } = await import(`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`);
    assert.equal(navArea('#content/journal/blog?from=blogs'), 'blogs');
    assert.equal(navArea(`#content/journal/blog/posts/${'a'.repeat(32)}/comments?from=blogs`), 'blogs');
    assert.equal(navArea('#content/journal/blog'), 'content');
    assert.equal(navArea('#content/journal?from=blogs'), 'content');
    assert.equal(navArea('#statistics?from=blogs'), 'general');
    const elements = { '#area-title': { focus() {} } };
    const panels = Object.keys(areas).map(key => ({ dataset: { panel: key } }));
    const links = Object.keys(areas).map(key => ({ dataset: { area: key }, setAttribute(name, value) { this[name] = value; }, removeAttribute(name) { delete this[name]; } }));
    const root = { dataset: {}, querySelector: key => elements[key], querySelectorAll: key => key === '[data-panel]' ? panels : links };
    globalThis.document = { title: '' };
    renderArea(root, 'content', false, 'blogs');
    assert.deepEqual(panels.filter(panel => !panel.hidden).map(panel => panel.dataset.panel), ['content']);
    assert.deepEqual(links.filter(link => link['aria-current']).map(link => link.dataset.area), ['blogs']);
    assert.equal(elements['#area-title'].textContent, 'Blogs'); assert.equal(document.title, 'Blogs · Vizyon CMS');
    assert.equal(root.dataset.area, 'content');
    delete globalThis.document;
});
