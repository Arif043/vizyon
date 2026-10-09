import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
const source = await readFile(new URL('../public/assets/js/dashboard/content-language.js', import.meta.url), 'utf8');
const { ContentLanguage } = await import(`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`);
globalThis.document = { createElement: () => ({}) };
globalThis.sessionStorage = { getItem: () => null, setItem() {}, removeItem() {} };
const languages = [{ locale: 'de-DE', prefix: 'de', label: 'Deutsch' }, { locale: 'en-GB', prefix: 'en', label: 'English' }];
function fixture(api = {}) {
    const nodes = {};
    const dashboard = { dataset: {} };
    const events = [];
    const root = { querySelector(selector) { return nodes[selector.slice(1)] ??= {
        hidden: true, value: '', events: {}, children: [], addEventListener(name, callback) { this.events[name] = callback; },
        append(child) { this.children.push(child); }, replaceChildren() { this.children = []; } }; },
        closest: () => dashboard, setAttribute() {}, dispatchEvent: event => events.push(event) };
    return { control: new ContentLanguage(root, api), nodes, dashboard, events, api };
}
test('header hides for zero or one language, shows for several and emits editing context', () => {
    const { control, nodes, dashboard, api, events } = fixture();
    control.render({ defaultLocale: null, languages: [] });
    assert.equal(nodes['content-language-control'].hidden, true);
    assert.equal(nodes['content-language-empty'].hidden, false);
    control.render({ defaultLocale: 'de-DE', languages: languages.slice(0, 1) });
    assert.equal(nodes['content-language-control'].hidden, true);
    control.render({ defaultLocale: 'de-DE', languages });
    assert.equal(nodes['content-language-control'].hidden, false);
    control.select('en-GB');
    assert.equal(api.contentLocale, 'en-GB');
    assert.equal(dashboard.dataset.contentLocale, 'en-GB');
    assert.equal(events.at(-1).detail.locale, 'en-GB');
    control.select('invalid');
    assert.equal(api.contentLocale, 'en-GB');
});
test('removed languages reset the context to the current default', () => {
    const { control, api } = fixture({ contentLocale: 'en-GB' });
    control.render({ defaultLocale: 'de-DE', languages: languages.slice(0, 1) });
    assert.equal(api.contentLocale, 'de-DE');
    control.reset();
    assert.equal(api.contentLocale, null);
});
test('loading, errors with retry and success are visible without document navigation', async () => {
    let finish;
    const { control, nodes } = fixture({ request: () => new Promise(resolve => { finish = resolve; }) });
    const pending = control.load();
    assert.equal(nodes['content-language-loading'].hidden, false);
    finish({ routing: { defaultLocale: 'de-DE', languages } });
    await pending;
    assert.equal(nodes['content-language-loading'].hidden, true);
    assert.equal(nodes['content-language-control'].hidden, false);
    control.reset();
    control.api.request = async () => { throw new Error('Offline'); };
    await control.load();
    assert.equal(nodes['content-language-error'].hidden, false);
    control.api.request = async () => ({ routing: { defaultLocale: 'de-DE', languages } });
    await control.load();
    assert.equal(nodes['content-language-error'].hidden, true);
});
test('a late load cannot overwrite a newly saved language policy or a logged-out state', async () => {
    let finish;
    const { control, api } = fixture({ request: () => new Promise(resolve => { finish = resolve; }) });
    const pending = control.load();
    control.render({ defaultLocale: 'en-GB', languages: languages.slice(1) });
    finish({ routing: { defaultLocale: 'de-DE', languages } });
    await pending;
    assert.equal(api.contentLocale, 'en-GB');
    control.reset();
    const second = control.load();
    control.reset();
    finish({ routing: { defaultLocale: 'de-DE', languages } });
    await second;
    assert.equal(api.contentLocale, null);
});
