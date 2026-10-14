import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const source = await readFile(new URL('../public/assets/js/dashboard/areas.js', import.meta.url), 'utf8');
const { areas, areaFromHash, renderArea } = await import(`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`);

test('all five areas have stable deep links and unknown keys fall back safely', () => {
    assert.equal(Object.keys(areas).length, 5);
    for (const key of Object.keys(areas)) assert.equal(areaFromHash(`#${key}`), key);
    assert.equal(areas.content, 'Inhalt');
    assert.equal(areaFromHash('#pages'), 'content');
    assert.equal(areaFromHash('#content/home'), 'content');
    for (const hash of ['', '#missing', '#toString', '#__proto__']) assert.equal(areaFromHash(hash), 'general');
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
