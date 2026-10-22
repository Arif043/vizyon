import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fixture, detail } from './Feature/Content/ui-fixture.mjs';
import { dialogs } from '../public/assets/js/dashboard/action-dialog.js';

const page = () => ({ ...detail(), status: 'draft', values: { title: '', seo: {}, version: 1 }, hasUnpublishedChanges: false });

test('page publication confirms the saved version, blocks duplicate writes and updates status through AJAX', async () => {
    const { browser, nodes, api } = fixture(async () => page()); await browser.load('#content/home');
    assert.equal(nodes['content-publication'].hidden, false); assert.equal(nodes['content-unpublish'].hidden, true);
    let finish, calls = 0;
    api.request = (url, body) => { calls++; assert.match(url, /home\/publish\?locale=de-DE/); assert.equal(body.version, 1); return new Promise(resolve => { finish = resolve; }); };
    const pending = browser.publication.change('publish'); await Promise.resolve();
    assert.equal(nodes['content-loading'].hidden, false); assert.equal(nodes['content-publish'].disabled, true);
    await browser.publication.change('publish'); assert.equal(calls, 1);
    finish({ ...page(), status: 'published', values: { ...page().values, version: 2 } }); await pending;
    assert.equal(nodes['content-publish'].hidden, true); assert.equal(nodes['content-unpublish'].hidden, false);
    assert.equal(nodes['content-success'].textContent, 'Seiteninhalte eingeblendet.'); assert.equal(browser.saving, false);
});

test('cancelled and dirty page publication never writes or discards inputs', async () => {
    const { browser, api } = fixture(async () => page()); await browser.load('#content/home'); let writes = 0;
    api.request = async () => { writes++; }; dialogs.confirm = () => false;
    await browser.publication.change('publish'); assert.equal(writes, 0);
    dialogs.confirm = () => true; browser.dirty = true;
    await browser.publication.change('publish'); assert.equal(writes, 0); assert.equal(browser.dirty, true);
});

test('page publication errors link required sections and expose retry/conflict states', async () => {
    const data = { ...page(), sections: [{ key: 'hero', label: 'Titelbereich', elements: [], values: {}, definitions: {} }] };
    const { browser, nodes, api } = fixture(async () => data); await browser.load('#content/home');
    api.request = async () => { throw Object.assign(new Error('Pflichtfelder ergänzen'), { status: 422, fields: { 'sections.hero.elements.title': 'Überschrift fehlt.' } }); };
    await browser.publication.change('publish');
    const link = nodes['content-error-fields'].children[0].children[0];
    assert.equal(link.href, '#content/home/sections/hero'); assert.match(link.textContent, /Titelbereich/);
    assert.equal(nodes['content-retry'].hidden, true);
    api.request = async () => { throw Object.assign(new Error('Neu laden'), { status: 409 }); };
    await browser.publication.change('publish'); assert.equal(nodes['content-reload'].hidden, false);
});

test('late confirmation cannot publish another page after navigation', async () => {
    const { browser, api } = fixture(async () => page()); await browser.load('#content/home'); let confirm, writes = 0;
    dialogs.confirm = () => new Promise(resolve => { confirm = resolve; }); api.request = async () => { writes++; };
    const pending = browser.publication.change('publish'); browser.generation++; confirm(true); await pending;
    assert.equal(writes, 0);
});
