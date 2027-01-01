import assert from 'node:assert/strict';
import { test } from 'node:test';
import { elementValues, hydrateElements, uploadPayload } from '../public/assets/js/dashboard/element-values.js';
import { hasContent, isEmpty, missingFields, putValues, templateOf, valuesOf } from '../public/assets/js/dashboard/funnel-template.js';

const text = (label, extra = {}) => ({ type: 'text', label, ...extra });
const template = { label: 'Landingpage', elements: { heading: text('Überschrift', { required: true }), button: text('Button') } };
const funnel = (page, hooks) => ({
    pageChoices: [{ key: 'landing', funnel: template }, { key: 'home', funnel: null }],
    nodes: [{ id: 'optin', type: 'optin', settings: { page, hooks } }],
});

test('the standard fields apply without a funnel page', () => {
    assert.equal(templateOf(funnel('', [])), null);
    assert.equal(templateOf(funnel('home', [])), null);
    assert.equal(templateOf(funnel('landing', [])), template);
});

test('heading lives on the hook, other values under the page, and nothing is dropped', () => {
    const hook = { name: 'A', heading: 'Alt', intro: 'Bleibt', content: { landing: { removed: 'x' }, other: { button: 'y' } } };
    const draft = funnel('landing', [hook]);
    assert.deepEqual(valuesOf(draft, hook), { heading: 'Alt', button: undefined });
    putValues(draft, hook, { heading: null, button: 'Los' });
    assert.equal(hook.heading, '');
    assert.equal(hook.intro, 'Bleibt');
    assert.deepEqual(hook.content, { landing: { removed: 'x', button: 'Los' }, other: { button: 'y' } });
});

test('empty values and required fields are recognised', () => {
    assert.ok([null, '', ' ', [], { url: '' }, { elements: { a: null } }].every(isEmpty));
    assert.ok(!isEmpty(0) && !isEmpty({ url: '/a' }));
    const first = { name: 'A', heading: '', intro: '' };
    assert.equal(missingFields(funnel('landing', [first])).length, 1);
    assert.equal(missingFields(funnel('', [first])).length, 0);
    assert.equal(hasContent(funnel('landing', [first]), first), false);
    assert.equal(hasContent(funnel('landing', [first]), { content: { landing: { button: 'Los' } } }), true);
});

test('a chosen file stays in the draft and becomes a multipart upload', () => {
    const definitions = { cover: { type: 'image', label: 'Titelbild' }, video: { type: 'video', label: 'Video' }, photos: { type: 'image_series', label: 'Fotos' } };
    const file = new File(['png'], 'cover.png', { type: 'image/png' });
    const saved = { cover: { mediaId: 'a', alt: 'Alt' }, video: { mediaId: 'b' }, photos: [{ id: 'p1', file, alt: 'Neu' }] };
    const state = hydrateElements(definitions, saved, [{ id: 'a', url: '/media/a/file' }]);
    assert.equal(state.cover.media.url, '/media/a/file');
    assert.equal(state.photos.items[0].file, file);
    state.cover.file = file;
    const values = elementValues(definitions, state);
    assert.deepEqual({ ...values.cover }, { file, alt: 'Alt' });
    assert.deepEqual({ ...values.video }, { mediaId: 'b' });
    assert.equal(hydrateElements(definitions, values).cover.file, file);
    assert.ok(!isEmpty(values.cover) && !isEmpty({ mediaId: 'a' }));

    const draft = { version: 1, hooks: [{ content: { landing: structuredClone(values) } }] };
    const form = uploadPayload(draft);
    assert.ok(form instanceof FormData);
    const content = JSON.parse(form.get('payload')).hooks[0].content.landing;
    assert.deepEqual(content.cover, { upload: 'f0', alt: 'Alt' });
    assert.deepEqual(content.photos, [{ id: 'p1', upload: 'f1', alt: 'Neu' }]);
    assert.ok(form.get('f0') instanceof Blob && form.get('f1') instanceof Blob);
    assert.ok(draft.hooks[0].content.landing.cover.file, 'the draft is not changed');
});

test('a funnel without new files is still sent as JSON', () => {
    const body = { version: 1, hooks: [{ content: { landing: { cover: { mediaId: 'a', alt: '' } } } }] };
    assert.deepEqual(uploadPayload(body), body);
    const many = Array.from({ length: 21 }, () => ({ file: new File(['x'], 'x.png') }));
    assert.throws(() => uploadPayload({ many }), /Maximal 20 Dateien/);
});
