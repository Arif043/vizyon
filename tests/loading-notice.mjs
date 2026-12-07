import { test } from 'node:test';
import assert from 'node:assert/strict';
import { setTimeout as wait } from 'node:timers/promises';
import { fixture } from './Feature/Content/ui-fixture.mjs';
import { loading, showLoading, hideLoading, revealWhenReady } from '../public/assets/js/dashboard/loading-notice.js';
import { Campaigns } from '../public/assets/js/dashboard/campaigns.js';

async function delayed(delay, run) {
    const previous = loading.delay; loading.delay = delay;
    try { await run(); } finally { loading.delay = previous; }
}

test('a fast load never shows its notice; a slow one shows it after the delay; saving shows it at once', () => delayed(20, async () => {
    const notice = { hidden: true };
    showLoading(notice); await wait(5); hideLoading(notice); await wait(30);
    assert.equal(notice.hidden, true);
    showLoading(notice); assert.equal(notice.hidden, true); await wait(30);
    assert.equal(notice.hidden, false); hideLoading(notice);
    showLoading(notice, true); assert.equal(notice.hidden, false);
}));

test('an area is revealed when its load is ready, at the latest after the delay, and never when superseded', () => delayed(20, async () => {
    const shown = [];
    let finish; const fast = new Promise(resolve => { finish = resolve; });
    revealWhenReady(fast, () => shown.push('fast')); assert.deepEqual(shown, []);
    finish(); await wait(0); assert.deepEqual(shown, ['fast']);
    revealWhenReady(new Promise(() => {}), () => shown.push('slow')); await wait(30);
    assert.deepEqual(shown, ['fast', 'slow']);
    let current = true; revealWhenReady(Promise.reject(new Error('x')), () => shown.push('stale'), () => current); current = false; await wait(30);
    assert.deepEqual(shown, ['fast', 'slow']);
}));

test('popups keep the loading notice hidden during a fast load', () => {
    let complete; const { root, nodes } = fixture(); // The fixture turns the delay off; set it again afterwards.
    return delayed(20, async () => {
        const ui = new Campaigns(root, { contentLocale: 'de-DE', request: () => new Promise(resolve => { complete = resolve; }) });
        const pending = ui.load('#popups'); assert.equal(nodes['campaign-loading'].hidden, true);
        complete({ campaigns: [], templates: {}, pages: {}, locale: 'de-DE', canEdit: true }); await pending; await wait(30);
        assert.equal(nodes['campaign-loading'].hidden, true); assert.equal(nodes['campaign-overview'].hidden, false);
    });
});
