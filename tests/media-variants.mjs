import { test } from 'node:test';
import assert from 'node:assert/strict';
import { popupElements } from '../public/assets/js/popups/elements.js';

const node = tag => ({ tag, children: [], append(...items) { this.children.push(...items); }, removeAttribute(key) { delete this[key]; } });
const desktop = 'a'.repeat(32), mobile = 'b'.repeat(32);
const metadata = kind => [desktop, mobile].map(id => ({ id, kind, status: 'ready', url: `/media/${id}/file` }));

test('public popup renderer selects mobile image/video sources with safe desktop fallbacks', () => {
    globalThis.document = { createElement: node };
    for (const type of ['image', 'video', 'image_series']) {
        const host = node('host'), value = { mediaId: desktop, alt: 'Garten', mobile: { mediaId: mobile } };
        popupElements(host, { media: { type } }, { media: type === 'image_series' ? [{ id: 'one', ...value }] : value }, metadata(type === 'video' ? 'video' : 'image'), '/site');
        const wrapper = host.children[0];
        assert.equal(wrapper.tag, type === 'video' ? 'video' : 'picture');
        assert.equal(wrapper.children[0].media, '(width < 48rem)');
        const [source, fallback] = wrapper.children;
        if (type === 'video') {
            assert.equal(wrapper.src, undefined);
            assert.equal(source.src, `/site/media/${mobile}/file`);
            assert.equal(fallback.src, `/site/media/${desktop}/file`);
        } else {
            assert.equal(source.srcset, `/site/media/${mobile}/file`);
            assert.equal(fallback.src, `/site/media/${desktop}/file`);
            assert.equal(fallback.alt, 'Garten');
        }
    }
});

test('unavailable or unsafe mobile media fall back to the validated desktop source', () => {
    globalThis.document = { createElement: node };
    for (const invalid of [{ kind: 'video' }, { status: 'queued' }, { url: 'https://untrusted.test/image' }]) {
        const host = node('host'), media = metadata('image'); Object.assign(media[1], invalid);
        popupElements(host, { photo: { type: 'image' } }, { photo: { mediaId: desktop, mobile: { mediaId: mobile } } }, media, '');
        assert.equal(host.children[0].tag, 'img');
        assert.equal(host.children[0].src, `/media/${desktop}/file`);
    }
});
