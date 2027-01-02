import assert from 'node:assert/strict';
import { test } from 'node:test';
import { elementValues, hydrateElements, uploadPayload } from '../public/assets/js/dashboard/element-values.js';
import { entryRole, isEmpty, overlay, stationOf, templateChoices, templateKey, variantValues, VARIANT_ROLES } from '../public/assets/js/dashboard/funnel-page-values.js';

const templates = { optin: { label: 'Standard', for: ['optin'] }, landing: { label: 'Landingpage', for: ['optin', 'sales'] }, offer: { label: 'Angebot', for: ['offer'] } };

test('a station offers its templates and falls back to the built-in one', () => {
    assert.deepEqual([stationOf('upsell'), stationOf('downsell'), stationOf('thanks')], ['offer', 'offer', 'thanks']);
    assert.deepEqual(templateChoices(templates, 'optin'), [['optin', 'Standard'], ['landing', 'Landingpage']]);
    assert.deepEqual([templateKey(templates, 'optin', 'landing'), templateKey(templates, 'optin', 'gone'), templateKey(templates, 'upsell', 'optin')], ['landing', 'optin', 'offer']);
});

const page = { heading: 'Seite', text: 'Gleich', list: [], link: { url: '/a', label: 'Los' } };

test('a variant inherits every field it did not change and shows the rest of the page', () => {
    assert.deepEqual(variantValues(page, page, { heading: 'Hook', text: 'Gleich', list: [], link: { label: 'Los', url: '/a' } }), { heading: 'Hook' });
    assert.deepEqual(overlay(page, { heading: 'Hook', text: '' }), { ...page, heading: 'Hook' });
    assert.deepEqual(overlay(page), page);
    assert.ok([null, undefined, '', [], { url: '' }].every(isEmpty));
    assert.ok(!isEmpty(0) && !isEmpty({ mediaId: 'a' }));
});

test('a deviation ends when it is emptied or equals the standard again', () => {
    const shown = { ...page, heading: 'Hook' };
    const before = { heading: 'Hook' };
    assert.deepEqual(variantValues(page, shown, shown, before), before);
    assert.deepEqual(variantValues(page, shown, { ...shown, heading: 'Seite' }, before), {});
    assert.deepEqual(variantValues(page, shown, { ...shown, heading: null }, before), {});
    assert.deepEqual(variantValues(page, page, page), {});
});

test('a file chosen for a variant differs from the standard file, an inherited one does not', () => {
    const file = name => ({ file: new File(['x'], name), alt: '' });
    const standard = { cover: file('a.png') };
    assert.deepEqual(variantValues(standard, standard, { cover: standard.cover }), {});
    const other = { cover: file('b.png') };
    assert.deepEqual(variantValues(standard, standard, other), other);
});

test('only the first page, and the application have variants', () => {
    assert.deepEqual(VARIANT_ROLES, ['optin', 'sales', 'apply']);
    assert.deepEqual([entryRole({}), entryRole({ sale: true })], ['optin', 'sales']);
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

    const draft = { version: 1, pages: [{ values: structuredClone(values) }] };
    const form = uploadPayload(draft);
    assert.ok(form instanceof FormData);
    const content = JSON.parse(form.get('payload')).pages[0].values;
    assert.deepEqual(content.cover, { upload: 'f0', alt: 'Alt' });
    assert.deepEqual(content.photos, [{ id: 'p1', upload: 'f1', alt: 'Neu' }]);
    assert.ok(form.get('f0') instanceof Blob && form.get('f1') instanceof Blob);
    assert.ok(draft.pages[0].values.cover.file, 'the draft is not changed');
});

test('a funnel without new files is still sent as JSON', () => {
    const body = { version: 1, pages: [{ values: { cover: { mediaId: 'a', alt: '' } } }] };
    assert.deepEqual(uploadPayload(body), body);
    const many = Array.from({ length: 21 }, () => ({ file: new File(['x'], 'x.png') }));
    assert.throws(() => uploadPayload({ many }), /Maximal 20 Dateien/);
});
