import { test } from 'node:test';
import assert from 'node:assert/strict';

/** A tiny DOM: enough for panels that build nodes, set attributes and listen. */
function element(tag = 'div') {
    return { tagName: tag.toUpperCase(), children: [], attributes: {}, events: {}, dataset: {}, hidden: false, textContent: '', value: '', checked: false, disabled: false, open: false, className: '',
        append(...children) { this.children.push(...children); }, replaceChildren(...children) { this.children = children; },
        addEventListener(key, callback) { this.events[key] = callback; }, setAttribute(key, value) { this.attributes[key] = String(value); } };
}
globalThis.document = { createElement: element };

const { MAX_HOOKS, addHook, bestHook, hookNumbers, hooksOf, removeHook } = await import('../public/assets/js/dashboard/funnel-hooks.js');
const { comparePanel } = await import('../public/assets/js/dashboard/funnel-panel-variants.js');
const { hookFields } = await import('../public/assets/js/dashboard/funnel-hook-fields.js');
const { tabTarget, variantTabs } = await import('../public/assets/js/dashboard/funnel-variant-tabs.js');
const { funnelChoices } = await import('../public/assets/js/dashboard/funnel-choices.js');
const { issues } = await import('../public/assets/js/dashboard/funnel-issues.js');
const { serialize } = await import('../public/assets/js/dashboard/funnel-model.js');

const all = tree => [tree, ...(tree.children ?? []).filter(item => typeof item === 'object').flatMap(all)];
const text = tree => all(tree).map(item => item.textContent).join(' ');
const byText = (tree, value) => all(tree).find(item => item.textContent === value);
const byLabel = (tree, value) => all(tree).find(item => item.attributes['aria-label'] === value);
const hook = (id, name, url = '') => ({ id, name, heading: name, intro: '', url });
const counts = (views, requests) => ({ views, requests, confirmations: 1, nextSteps: 1 });
const funnel = (hooks = [hook('aaaaaaa1', 'Standard', 'https://shop.example/c?h=aaaaaaa1'), hook('bbbbbbb2', 'Postfach')]) => ({
    id: 'f'.repeat(32), version: 1, edges: [], booked: {}, clicks: {}, nodes: [{ id: 'optin', type: 'optin', title: '', settings: { path: '/c', hooks, hookRandom: false } }],
    stats: {}, hookStats: { other: { aaaaaaa1: counts(100, 10), bbbbbbb2: counts(40, 10) }, s1: { bbbbbbb2: counts(10, 10), ccccccc3: counts(5, 1) } },
});
const panel = (data, extra = {}) => {
    const ctx = { funnel: data, errors: {}, source: '', edit: change => change(), ...extra };
    const root = element(); root.append(...comparePanel(ctx)); return root;
};

test('numbers per hook, per source, with removed hooks counted for the standard one', () => {
    const rows = hookNumbers(funnel());
    assert.deepEqual(rows.map(row => [row.views, row.requests, row.rate]), [[105, 11, 10.5], [50, 20, 40]]);
    assert.deepEqual(hookNumbers(funnel(), 's1').map(row => row.views), [5, 10]);
});

test('the best rate is marked only when two hooks have enough people and one leads', () => {
    const row = (id, views, rate) => ({ hook: { id }, views, rate });
    assert.equal(bestHook([row('a', 30, 10), row('b', 30, 20)]), 'b');
    assert.equal(bestHook([row('a', 300, 10), row('b', 29, 90)]), '');
    assert.equal(bestHook([row('a', 30, 10), row('b', 30, 10)]), '');
    assert.match(text(panel(funnel())), /Beste Eintragungsrate/);
    const traced = text(panel(funnel(), { source: 's1' }));
    assert.match(traced, /Noch zu wenig Daten/); assert.doesNotMatch(traced, /Beste Eintragungsrate/);
});

const fields = (data, index, extra = {}) => {
    const ctx = { funnel: data, errors: {}, edit: change => change(), ...extra };
    const root = element(); root.append(...hookFields(ctx, hooksOf(data)[index], index, extra.remove ?? (() => {}))); return root;
};

test('variants are added up to the cap, removed and sent with the draft', () => {
    const data = funnel();
    const added = addHook(data, () => 0.5);
    assert.equal(added.id, '7fffffff'); assert.equal(added.name, 'Aufhänger 3');
    removeHook(data, '7fffffff');
    assert.deepEqual(serialize(data).nodes[0].settings.hooks.map(item => item.id), ['aaaaaaa1', 'bbbbbbb2']);
    while (addHook(data)) { /* up to the cap */ }
    assert.equal(hooksOf(data).length, MAX_HOOKS);
    const one = funnel([hook('aaaaaaa1', 'Standard')]); removeHook(one, 'aaaaaaa1'); assert.equal(hooksOf(one).length, 1);
});

test('the tabs name the standard and every variant and are operable by keys', () => {
    const selected = [];
    const bar = variantTabs(hooksOf(funnel()), 'aaaaaaa1', { select: id => selected.push(id), add: () => selected.push('add') });
    const tabs = all(bar).filter(item => item.attributes.role === 'tab');
    assert.deepEqual(tabs.map(item => [item.textContent, item.attributes['aria-selected'], item.tabIndex]), [['Standard', 'true', 0], ['Postfach', 'false', -1]]);
    tabs[0].events.keydown({ key: 'ArrowLeft', preventDefault() {} });
    byText(bar, 'Variante hinzufügen').events.click();
    assert.deepEqual(selected, ['bbbbbbb2', 'add']);
    assert.deepEqual(['ArrowRight', 'Home', 'End', 'Tab'].map(key => tabTarget(key, 2, 3)), [0, 0, 2, -1]);
    assert.equal(byText(variantTabs(hooksOf(funnel()), 'aaaaaaa1', { select() {} }), 'Variante hinzufügen'), undefined);
});

test('a variant copies its address, can be removed and the standard cannot', async () => {
    const data = funnel(); const copied = []; let removed = 0;
    Object.defineProperty(globalThis, 'navigator', { value: { clipboard: { writeText: async value => copied.push(value) } }, configurable: true });
    const standard = fields(data, 0);
    await byLabel(standard, 'Adresse kopieren von „Standard“').events.click();
    assert.deepEqual(copied, ['https://shop.example/c?h=aaaaaaa1']); assert.match(text(standard), /Kopiert\./);
    assert.equal(byText(standard, 'Variante löschen'), undefined);
    const variant = fields(data, 1, { remove: () => { removed += 1; } });
    assert.match(text(variant), /Keine Adresse/);
    byText(variant, 'Variante löschen').events.click();
    assert.equal(removed, 1);
});

test('visitors without a variant link can be spread', () => {
    const data = funnel();
    const box = all(panel(data)).find(item => item.id === 'funnel-hook-random'); box.checked = true; box.events.change();
    assert.equal(data.nodes[0].settings.hookRandom, true);
});

test('a variant without deviations is no warning of the path', () => {
    const data = funnel(); data.pages = [{ role: 'optin', path: '/c', missing: [], variants: {} }];
    assert.equal(issues(data).some(item => /weicht/.test(item.text)), false);
});

test('channel text and temperature are edited', () => {
    const data = funnel(); const view = fields(data, 1);
    const byId = id => all(view).find(item => item.id === `funnel-field-hook-bbbbbbb2-${id}`);
    for (const [key, value] of [['channelText', 'Lies das'], ['temperature', 'cold']]) {
        byId(key).value = value; (byId(key).events.input ?? byId(key).events.change)();
    }
    assert.deepEqual([hooksOf(data)[1].channelText, hooksOf(data)[1].temperature], ['Lies das', 'cold']);
    assert.match(text(fields(data, 1)), /Beginne beim Problem/);
});

test('embedded forms can name a hook', () => {
    const offer = { id: 'a'.repeat(32), title: 'Liste', locale: 'de-DE', published: true, hooks: [{ id: '11111111', name: 'Standard' }, { id: '22222222', name: 'Postfach' }] };
    assert.deepEqual(funnelChoices(offer).map(([value]) => value), [offer.id, `${offer.id}:22222222`]);
    assert.match(funnelChoices(offer)[1][1], /Aufhänger „Postfach“/);
});

test('a popup with a download field builds the form block for the offer and its hook', async () => {
    const { popupFunnel } = await import('../public/assets/js/popups/funnel.js');
    const before = globalThis.document;
    const styles = [];
    globalThis.document = { createElement: element, querySelector: () => null, head: { append: link => styles.push(link) }, documentElement: { lang: 'de-DE' } };
    const host = Object.assign(element('section'), { dataset: {} });
    let loaded = 0;
    popupFunnel(host, `${'a'.repeat(32)}:22222222`, '/cms', class { load() { loaded++; } });
    assert.deepEqual(host.dataset, { funnel: 'a'.repeat(32), basePath: '/cms', locale: 'de-DE', hook: '22222222' });
    assert.equal(loaded, 1); assert.equal(styles.length, 1);
    assert.equal(popupFunnel(host, 'nonsense', ''), null);
    globalThis.document = before;
});
