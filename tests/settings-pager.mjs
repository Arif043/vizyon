import { test } from 'node:test';
import assert from 'node:assert/strict';

globalThis.location = { hash: '#general/seo' };
globalThis.history = { replaceState: (state, title, hash) => { location.hash = hash; }, pushState() {} };
const { SettingsPager } = await import('../public/assets/js/dashboard/settings-pager.js');

function root() {
    const attributes = {};
    return {
        dataset: {}, offsetWidth: 0, attributes,
        querySelector: () => null,
        setAttribute(name, value) { attributes[name] = value; },
        removeAttribute(name) { delete attributes[name]; },
    };
}

test('closing a pushed Allgemein page slides the list back in from the left', () => {
    const node = root(); const pager = new SettingsPager(node);
    node.dataset.paged = 'seo';
    pager.popped('seo');
    assert.equal(node.dataset.paged, undefined);
    assert.equal(location.hash, '#general');
    assert.equal(node.attributes['data-push'], 'back');
});

test('closing a page that is not shown does not animate', () => {
    const node = root(); const pager = new SettingsPager(node);
    pager.popped('seo');
    assert.equal(node.attributes['data-push'], undefined);
});
