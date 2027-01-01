import { test } from 'node:test';
import assert from 'node:assert/strict';

/** A tiny DOM: enough for widgets that build nodes, set attributes and listen. */
function element(tag = 'div') {
    return { tagName: tag.toUpperCase(), children: [], attributes: {}, dataset: {}, events: {}, textContent: '', value: '', className: '',
        append(...children) { this.children.push(...children); }, replaceChildren(...children) { this.children = children; },
        addEventListener(key, callback) { this.events[key] = callback; }, setAttribute(key, value) { this.attributes[key] = String(value); } };
}
globalThis.document = { createElement: element };

const { afterPanel } = await import('../public/assets/js/dashboard/funnel-panel-after.js');
const { ladderPanel } = await import('../public/assets/js/dashboard/funnel-panel-ladder.js');
const { renderLadder } = await import('../public/assets/js/dashboard/funnel-ladder.js');
const { targetFields } = await import('../public/assets/js/dashboard/funnel-targets.js');
const { downloadRoute } = await import('../public/assets/js/dashboard/download-routes.js');
const { currentHash } = await import('../public/assets/js/dashboard/areas.js');
const { serialize } = await import('../public/assets/js/dashboard/funnel-model.js');

const all = tree => [tree, ...(tree.children ?? []).filter(item => typeof item === 'object').flatMap(all)];
const text = tree => all(tree).map(item => item.textContent).join(' ');
const byId = (tree, id) => all(tree).find(item => item.id === id);
const id = letter => letter.repeat(32);
const funnel = (extra = {}) => ({ id: id('a'), name: 'Checkliste', locale: 'de-DE', published: true, version: 1, nodes: [], edges: [], stats: {},
    targets: [{ id: id('a'), name: 'Checkliste', locale: 'de-DE', published: true, page: true }, { id: id('b'), name: 'Kurs', locale: 'de-DE', published: false, page: true }],
    newsletter: { service: { name: 'Reach', configured: false, tags: false } }, ...extra });
const context = data => ({ funnel: data, errors: {}, edit: change => change() });
const panel = (build, ctx) => { const root = element(); root.append(...build(ctx)); return root; };

test('"Danach" offers nothing, another funnel or ongoing e-mails and explains what is missing', () => {
    const data = funnel(); const ctx = context(data);
    const kind = byId(panel(afterPanel, ctx), 'funnel-after-kind');
    kind.value = 'funnel'; kind.events.change();
    const choice = byId(panel(afterPanel, ctx), 'funnel-after-funnel');
    assert.equal(choice.children[1].textContent, 'Kurs (Entwurf)');
    data.after = { kind: 'broadcast', funnel: '', tag: 'Rundbrief' };
    assert.match(text(panel(afterPanel, ctx)), /Reach ist noch nicht eingerichtet/);
    data.followUp = { sender: 'newsletter' };
    assert.match(text(panel(afterPanel, ctx)), /regelt selbst/);
});

test('a button leads to an address or to another funnel', () => {
    let value = '/termin';
    const build = () => { const root = element(); root.append(...targetFields(context(funnel()), { id: 'x', value, label: 'Ziel', change: next => { value = next; } })); return root; };
    const select = byId(build(), 'x-funnel');
    assert.equal(byId(build(), 'x').value, '/termin');
    select.value = id('b'); select.events.change();
    assert.equal(value, `funnel:${id('b')}`);
    assert.equal(byId(build(), 'x'), undefined);
});

test('the ladder lists the steps from the top, marks empty ones and shows the ways', () => {
    const root = element();
    renderLadder(root, [funnel({ ladder: { stage: 'lead', price: null },
        transitions: { out: [{ id: id('b'), name: 'Kurs', via: ['after'], views: 2, requests: 0, confirmations: 0, handovers: 3 }], in: [] } })]);
    const stages = all(root).filter(item => item.attributes['data-stage']).map(item => item.attributes['data-stage']);
    assert.deepEqual(stages, ['premium', 'core', 'entry', 'lead']);
    assert.match(text(root), /Erst einen Funnel zum Laufen bringen/);
    assert.match(text(root), /↑ zu „Kurs“ \(nach dem Follow-up\): 2 Besucher, 0 eingetragen, 0 bestätigt, 3 übernommen/);
    assert.equal(all(root).filter(item => item.className === 'funnel-issue').length, 3);
});

test('stage and price are edited and sent with the funnel; old hashes lead to the section', () => {
    const data = funnel({ ladder: { stage: 'lead', price: null } }); const ctx = context(data);
    const price = byId(panel(ladderPanel, ctx), 'funnel-price');
    price.value = '49'; price.events.input();
    assert.deepEqual(serialize(data).ladder, { stage: 'lead', price: '49' });
    assert.equal(currentHash(`#downloads/${id('a')}/after`), `#funnels/${id('a')}/after`);
    assert.equal(currentHash('#downloadsx'), '#downloadsx');
    assert.deepEqual(downloadRoute('#funnels/ladder'), { view: 'ladder' });
    assert.equal(downloadRoute(`#funnels/${id('a')}/after`).step, 'after');
    assert.equal(downloadRoute(`#funnels/${id('a')}/settings/ladder`).section, 'ladder');
});
