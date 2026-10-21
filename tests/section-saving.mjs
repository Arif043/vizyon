import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fixture, detail } from './Feature/Content/ui-fixture.mjs';

const definitions = {
    text: { type: 'text', label: 'Text', order: 0 }, number: { type: 'number', label: 'Zahl', order: 1 },
    image: { type: 'image', label: 'Bild', order: 2 }, gallery: { type: 'image_series', label: 'Galerie', order: 3 },
    cards: { type: 'container', label: 'Karten', order: 4, repeatable: true, allowAdd: false,
        elements: { text: { type: 'text', label: 'Name', order: 0 } } },
};
const page = () => ({ ...detail(), media: [{ id: 'media1', url: '/media/media1/file' }], sections: [{ key: 'hero', label: 'Hero', elements: [], definitions,
    values: { text: 'Gespeichert', number: 0, image: { mediaId: 'media1', alt: 'Garten' }, gallery: [{ id: 'photo1', mediaId: 'media1', alt: 'Galeriebild' }],
        cards: [{ id: 'stable1', elements: { text: 'Baumpflege' } }] } }] });

test('saved section values hydrate typed inputs, media references and stable container IDs', async () => {
    const { browser, nodes } = fixture(async () => page());
    await browser.load('#content/home/sections/hero');
    assert.equal(browser.elements.state.text.value, 'Gespeichert');
    assert.equal(browser.elements.state.number.value, '0');
    assert.equal(browser.elements.state.cards.instances[0].id, 'stable1');
    assert.equal(browser.elements.state.image.file, null);
    assert.equal(browser.elements.state.image.mediaId, 'media1');
    const body = browser.elements.payload(browser.data); const payload = JSON.parse(body.get('payload'));
    assert.equal(payload.elements.number, 0); assert.equal(payload.elements.image.mediaId, 'media1');
    assert.equal(payload.elements.gallery[0].id, 'photo1');
    assert.equal(nodes['content-element-save'].hidden, false);
});

test('section saves use AJAX multipart, block duplicate submits and navigation, and hydrate the response', async () => {
    const { browser, nodes, api } = fixture(async () => page());
    await browser.load('#content/home/sections/hero');
    browser.elements.state.text.value = 'Neuer Inhalt'; browser.dirty = true;
    let finish; let calls = 0;
    api.request = (url, body, headers, timeout) => {
        calls++; assert.match(url, /home\/sections\/hero\?locale=de-DE$/); assert.equal(timeout, 300000);
        assert.equal(JSON.parse(body.get('payload')).elements.text, 'Neuer Inhalt');
        return new Promise(resolve => { finish = resolve; });
    };
    const pending = browser.saveSection(); await browser.saveSection();
    assert.equal(calls, 1); assert.equal(nodes['content-loading'].hidden, false);
    assert.equal(nodes['content-element-fields'].disabled, true); assert.equal(await browser.allowLeave(), false);
    const saved = page(); saved.values.version = 1; saved.sections[0].values.text = 'Neuer Inhalt'; finish(saved); await pending;
    assert.equal(browser.dirty, false); assert.equal(browser.data.values.version, 1);
    assert.equal(nodes['content-success'].hidden, false); assert.equal(nodes['content-element-fields'].disabled, false);
});

test('server field errors and conflicts preserve all drafts and offer a deliberate reload', async () => {
    const { browser, nodes, api } = fixture(async () => page());
    await browser.load('#content/home/sections/hero');
    const entry = browser.elements.state.text; entry.value = 'Entwurf'; browser.dirty = true;
    api.request = async () => { throw Object.assign(new Error('Text prüfen'), { status: 422, fields: { 'elements.text': 'Ungültiger Text' } }); };
    await browser.saveSection();
    assert.equal(browser.elements.state.text.value, 'Entwurf');
    assert.equal(nodes[`element-${entry.id}-value`].attributes['aria-invalid'], 'true');
    assert.equal(nodes['content-element-errors'].children.length, 1);
    assert.equal(nodes['content-title-dialog'].open, undefined);
    api.request = async () => { throw Object.assign(new Error('Veraltete Version'), { status: 409 }); };
    await browser.saveSection(); assert.equal(nodes['content-reload'].hidden, false);
    assert.equal(nodes['content-retry'].hidden, true); assert.equal(browser.dirty, true);
});

test('new uploads are encoded with metadata in the same request while saved IDs remain unchanged', async () => {
    const { browser } = fixture(async () => page()); await browser.load('#content/home/sections/hero');
    const image = new Blob(['image content'], { type: 'image/png' });
    browser.elements.state.image.file = image;
    const form = browser.elements.payload(browser.data); const payload = JSON.parse(form.get('payload'));
    assert.equal(payload.elements.image.upload, 'f0'); assert.equal(payload.elements.image.mediaId, undefined);
    assert.equal(form.get('f0').size, image.size);
    assert.equal(payload.elements.gallery[0].mediaId, 'media1');
});

test('responsive media round-trips saved variants and stages independent desktop/mobile uploads', async () => {
    const data = page();
    data.media.push({ id: 'mobile1', url: '/media/mobile1/file' });
    data.sections[0].values.image.mobile = { mediaId: 'mobile1', alt: 'Mobiler Garten' };
    const { browser, nodes } = fixture(async () => data); await browser.load('#content/home/sections/hero');
    const image = browser.elements.state.image;
    assert.equal(image.mobile.media.url, '/media/mobile1/file');
    assert.equal(image.mobile.alt, 'Mobiler Garten');
    assert.ok(nodes[`element-${image.mobile.id}-file`]);
    const encode = () => JSON.parse(browser.elements.payload(browser.data).get('payload')).elements.image;
    assert.deepEqual(encode().mobile, { mediaId: 'mobile1', alt: 'Mobiler Garten' });
    image.mobile.file = new Blob(['mobile'], { type: 'image/png' });
    assert.equal(encode().mediaId, 'media1'); assert.equal(encode().mobile.upload, 'f0');
    image.file = new Blob(['desktop'], { type: 'image/png' });
    const both = encode(); assert.notEqual(both.upload, both.mobile.upload);
    const form = browser.elements.payload(browser.data);
    assert.equal(form.get(both.upload).size, image.file.size);
    assert.equal(form.get(both.mobile.upload).size, image.mobile.file.size);
    image.mobile.file = null; image.mobile.mediaId = null;
    assert.equal(encode().mobile, undefined);
    image.file = null; image.mediaId = null; image.mobile.mediaId = 'mobile1';
    assert.throws(encode, /Desktop-Datei/);
});

test('mobile image errors map to their own input and preserve the desktop selection', async () => {
    const { browser, nodes, api } = fixture(async () => page()); await browser.load('#content/home/sections/hero');
    const image = browser.elements.state.image;
    api.request = async () => { throw Object.assign(new Error('Mobile-Datei prüfen'), { status: 422, fields: { 'elements.image.mobile': 'Ungültiges Bild' } }); };
    await browser.saveSection();
    assert.equal(nodes[`element-${image.mobile.id}-file`].attributes['aria-invalid'], 'true');
    assert.equal(nodes[`element-${image.id}-file`].attributes['aria-invalid'], undefined);
    assert.equal(image.mediaId, 'media1');
});
