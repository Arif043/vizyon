import { test } from 'node:test';
import assert from 'node:assert/strict';

/** A tiny DOM: enough for panels that build nodes, set attributes and listen. */
function element(tag = 'div') {
    return { tagName: tag.toUpperCase(), children: [], attributes: {}, events: {}, hidden: false, textContent: '', value: '', checked: false, disabled: false, open: false, className: '',
        append(...children) { this.children.push(...children); }, replaceChildren(...children) { this.children = children; },
        addEventListener(key, callback) { this.events[key] = callback; }, setAttribute(key, value) { this.attributes[key] = String(value); } };
}
globalThis.document = { createElement: element };

const { MAX_HOOKS, addHook, bestHook, hookNumbers, hooksOf, moveHook, removeHook } = await import('../public/assets/js/dashboard/funnel-hooks.js');
const { formPanel } = await import('../public/assets/js/dashboard/funnel-panel-pages.js');
const { chainSteps } = await import('../public/assets/js/dashboard/funnel-chain.js');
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
    const root = element(); root.append(...formPanel(ctx)); return root;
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

test('hooks are added up to the cap, moved, removed and sent with the draft', () => {
    const data = funnel();
    const added = addHook(data, () => 0.5);
    assert.equal(added.id, '7fffffff'); assert.equal(added.name, 'Aufhänger 3');
    moveHook(data, 2, -1); assert.deepEqual(hooksOf(data).map(item => item.id), ['aaaaaaa1', '7fffffff', 'bbbbbbb2']);
    removeHook(data, '7fffffff');
    assert.deepEqual(serialize(data).nodes[0].settings.hooks.map(item => item.id), ['aaaaaaa1', 'bbbbbbb2']);
    while (addHook(data)) { /* up to the cap */ }
    assert.equal(hooksOf(data).length, MAX_HOOKS);
    assert.equal(byText(panel(data), 'Aufhänger hinzufügen').disabled, true);
    const one = funnel([hook('aaaaaaa1', 'Standard')]); removeHook(one, 'aaaaaaa1'); assert.equal(hooksOf(one).length, 1);
});

test('the panel edits, reorders by buttons, copies addresses and switches the distribution', async () => {
    const data = funnel(); const copied = [];
    Object.defineProperty(globalThis, 'navigator', { value: { clipboard: { writeText: async value => copied.push(value) } }, configurable: true });
    const view = panel(data);
    await byLabel(view, 'Adresse von „Standard“ kopieren').events.click();
    assert.deepEqual(copied, ['https://shop.example/c?h=aaaaaaa1']); assert.match(text(view), /Kopiert\./);
    assert.match(text(view), /Keine Adresse/);
    const box = all(view).find(item => item.id === 'funnel-hook-random'); box.checked = true; box.events.change();
    assert.equal(data.nodes[0].settings.hookRandom, true);
    const input = all(view).find(item => item.id === 'funnel-field-hook-bbbbbbb2-heading'); input.value = 'Neu'; input.events.input();
    assert.equal(hooksOf(data)[1].heading, 'Neu');
    byLabel(view, '„Postfach“ nach oben schieben').events.click();
    assert.equal(hooksOf(data)[0].id, 'bbbbbbb2');
    byLabel(panel(data), '„Standard“ entfernen').events.click();
    assert.equal(hooksOf(data).length, 1);
});

test('the chain names the number of hooks, and a hook without texts is a hint', () => {
    assert.deepEqual(chainSteps(funnel())[1].lines, ['2 Aufhänger']);
    assert.deepEqual(chainSteps(funnel([hook('aaaaaaa1', 'Standard')]))[1].lines, []);
    const data = funnel(); hooksOf(data)[1].heading = '';
    assert.match(issues(data).map(item => item.text).join(' '), /„Postfach“ hat keine eigenen Texte/);
});
