import { test } from 'node:test';
import assert from 'node:assert/strict';

/** A tiny DOM: enough for widgets that build nodes, set attributes and listen. */
function element(tag = 'div') {
    return { tagName: tag.toUpperCase(), children: [], attributes: {}, dataset: {}, events: {}, hidden: false, textContent: '', value: '', checked: false, disabled: false, className: '',
        append(...children) { this.children.push(...children); }, replaceChildren(...children) { this.children = children; },
        addEventListener(key, callback) { this.events[key] = callback; }, setAttribute(key, value) { this.attributes[key] = String(value); },
        removeAttribute(key) { delete this.attributes[key]; }, getAttribute(key) { return this.attributes[key] ?? null; },
        toggleAttribute(key, on) { if (on) this.attributes[key] = ''; else delete this.attributes[key]; }, contains: () => false, focus() { this.focused = true; } };
}
globalThis.document = { createElement: element };

const { chainSteps, renderChain } = await import('../public/assets/js/dashboard/funnel-chain.js');
const { renderList, listNumbers } = await import('../public/assets/js/dashboard/funnel-list.js');
const { shippingPanel } = await import('../public/assets/js/dashboard/funnel-shipping.js');
const { followUpPanel } = await import('../public/assets/js/dashboard/funnel-panel-followup.js');
const { sourcesPanel } = await import('../public/assets/js/dashboard/funnel-panel-sources.js');
const { FunnelDetail } = await import('../public/assets/js/dashboard/funnels.js');

const all = tree => [tree, ...(tree.children ?? []).filter(item => typeof item === 'object').flatMap(all)];
const text = tree => all(tree).map(item => item.textContent).join(' ');
const byId = (tree, id) => all(tree).find(item => item.id === id);
const byText = (tree, value) => all(tree).find(item => item.textContent === value);
const node = (id, type, settings = {}, title = id) => ({ id, type, title, x: 0, y: 0, settings });
const service = { name: 'Hostinger Reach', configured: true, tags: true };
const funnel = (followUp = {}, newsletter = {}) => ({ id: 'a'.repeat(32), name: 'Checkliste', version: 1, published: false, newsletterOnly: false,
    nodes: [node('other', 'source', { kind: 'other' }, 'Direkt'), node('optin', 'optin', { hooks: [{ id: 'aaaaaaa1', name: 'Standard', heading: '', intro: '', url: '' }] }), node('welcome', 'welcome', {}), node('confirm', 'confirm'), node('thanks', 'thanks', { heading: 'H', label: 'L' }),
        node('m0', 'mail', { day: 0, email: 'Eins' }), node('m1', 'mail', { day: 2, email: 'Zwei' })],
    emails: ['Eins', 'Zwei'].map(id => ({ id, name: id, subject: id, body: 'a', link: '' })),
    edges: [['other', 'optin'], ['optin', 'confirm'], ['confirm', 'thanks'], ['thanks', 'm0'], ['m0', 'm1']].map(([from, to]) => ({ from, to })),
    stats: { other: { other: 100, optin: 100, confirm: 8, thanks: 6, m0: 6, m1: 5 } }, booked: {}, clicks: {},
    followUp: { sender: 'vizyon', tags: [], consent: true, ...followUp }, newsletter: { service, tags: ['Kunden'], automations: [], mails: [], ...newsletter } });
const context = data => { const ctx = { funnel: data, errors: {}, source: '', edits: 0, edit: change => { ctx.edits++; change(); }, trace: id => { ctx.traced = id; } }; return ctx; };
const panel = (build, ctx) => { const root = element(); root.append(...build(ctx)); return root; };

test('the chain has its eight steps in order, rates between them and the weakest step marked with a reason', () => {
    const steps = chainSteps(funnel());
    assert.deepEqual(steps.map(step => step.key), ['sources', 'hooks', 'form', 'signup', 'thanks', 'goal', 'followup', 'after']);
    assert.equal(steps[2].weak, 'Engpass: Nur 8 % tragen sich ein (Richtwert 20 %).');
    assert.equal(steps[3].between.rate, 8); assert.equal(steps[3].weakBefore, true);
    assert.match(steps[3].lines[0], /Noch kein Angebot nach dem Eintragen/);
    assert.equal(steps[5].figure, '–'); assert.match(steps[5].lines[0], /Noch kein Ziel/);
    assert.equal(steps[6].badge, 'Vizyon'); assert.equal(steps[6].figure, '2 E-Mails');
    const list = element(); renderChain(list, funnel(), { selected: 'form' });
    const card = all(list).find(item => item.attributes['aria-current']);
    assert.equal(card.attributes.href, `#funnels/${'a'.repeat(32)}/form`);
    assert.match(text(list), /8 % gehen weiter, 92 springen ab/);
});

test('a traced source limits every number and links are not split by source', () => {
    const data = funnel(); data.nodes.push(node('s1', 'source', { kind: 'link', target: 'x' }, 'LinkedIn'), node('l1', 'link', { target: '/a' }));
    data.stats.s1 = { s1: 7, optin: 7, confirm: 3 }; data.clicks = { l1: 4 };
    assert.equal(chainSteps(data, 's1')[0].figure, '7 Besucher');
    assert.match(chainSteps(data, 's1')[6].lines.at(-1), /nicht je Quelle/);
    assert.match(chainSteps(data)[6].lines.at(-1), /Links in E-Mail: 1 · 4 Klicks/);
    const ctx = context(data); byText(panel(sourcesPanel, ctx), 'Nachverfolgen').events.click(); assert.equal(ctx.traced, 'other');
});

test('the list has one row per funnel with four numbers, "–" without data, and free downloads apart', () => {
    assert.deepEqual(listNumbers(funnel()), ['100', '8', '6', '–']);
    assert.deepEqual(listNumbers({ stats: {}, edges: [] }), ['–', '–', '–', '–']);
    const nodes = {}; const get = key => nodes[key] ??= element();
    renderList(get, [funnel()], [{ id: 'b'.repeat(32), title: 'Preise', requiresEmail: false, published: true, downloads: 2 }, { id: 'a'.repeat(32), requiresEmail: true }]);
    assert.equal(nodes.rows.children.length, 1); assert.match(text(nodes.rows), /Checkliste.*Entwurf.*Besucher 100/s);
    assert.equal(nodes['free-list'].children.length, 1); assert.equal(nodes['free-empty'].hidden, true); assert.equal(nodes['list-empty'].hidden, true);
    renderList(get, [], []); assert.equal(nodes['list-empty'].hidden, false); assert.equal(nodes['list-table'].hidden, true);
});

test('e-mails move, are removed and added by buttons', () => {
    const data = funnel(); const ctx = context(data);
    let view = panel(followUpPanel, ctx);
    all(view).find(item => item.attributes['aria-label'] === 'E-Mail 2 nach oben schieben').events.click();
    assert.deepEqual(data.nodes.filter(item => item.type === 'mail').map(item => item.settings.email), ['Zwei', 'Eins']);
    view = panel(followUpPanel, ctx);
    const pick = byId(view, 'funnel-field-email-existing'); pick.value = 'Eins'; pick.events.change();
    byText(view, 'In die Reihe aufnehmen').events.click();
    assert.equal(data.nodes.filter(item => item.type === 'mail').length, 3);
    byText(panel(followUpPanel, ctx), 'Entfernen').events.click();
    assert.equal(data.nodes.filter(item => item.type === 'mail').length, 2);
});

test('the newsletter service shows its automation read-only', () => {
    const automations = [{ id: 'a', name: 'Start', trigger: 'segment', emails: [{ id: 'x', wait: 0 }, { id: 'y', wait: 1440 }] }];
    const mails = [{ id: 'x', subject: 'Hallo', sent: 10 }, { id: 'y', subject: 'Weiter', sent: 5 }];
    const data = funnel({ sender: 'newsletter' }, { automations, mails, configured: true, fetchedAt: '2026-12-31T10:00:00+00:00' });
    data.nodes.push(node('reach', 'reach', { automation: 'a' }));
    const view = panel(followUpPanel, context(data));
    assert.match(text(view), /Hallo.*sofort.*Weiter.*nach 1 Tag.*50 % weniger/s);
    assert.match(text(view), /bleiben gespeichert/);
});

test('"Versand" shows tags only when the service sends, with its name from the server', () => {
    const own = panel(shippingPanel, context(funnel()));
    assert.match(text(own), /Newsletter-Dienst \(Hostinger Reach\)/); assert.equal(byId(own, 'funnel-tags'), undefined);
    const ctx = context(funnel({ sender: 'newsletter' })); const handed = panel(shippingPanel, ctx);
    const box = byId(handed, 'funnel-tag-0'); box.checked = true; box.events.change();
    assert.deepEqual(ctx.funnel.followUp.tags, ['Kunden']);
    const input = byId(handed, 'funnel-tags'); input.value = ' A ,, a, B '; input.events.input();
    assert.deepEqual(ctx.funnel.followUp.tags, ['a', 'B']);
    const kept = context(funnel({ tags: ['Alt'] })); byText(panel(shippingPanel, kept), 'Tags entfernen').events.click();
    assert.deepEqual(kept.funnel.followUp.tags, []);
    const off = panel(shippingPanel, context(funnel({}, { service: { ...service, configured: false } })));
    assert.equal(byId(off, 'funnel-sender-newsletter').disabled, true);
});

test('a panel saves the draft, keeps it on field errors and drops it on discard', async () => {
    const nodes = {}; const root = element(); root.querySelector = selector => nodes[selector] ??= element();
    let fail = true; const sent = []; const stored = [];
    const owner = { days: 30, period() {}, stored: item => stored.push(item), api: { request: async (path, payload) => {
        sent.push([path, payload]);
        if (fail) throw Object.assign(new Error('Bitte prüfen.'), { status: 422, fields: { 'optin.hooks.0.heading': 'Zu lang.' } });
        return { funnel: { ...funnel(), version: 2 } };
    } } };
    const view = new FunnelDetail(root, owner);
    view.show({ id: funnel().id, section: '', step: 'hooks' }, funnel());
    const box = nodes['#funnel-panel'];
    const input = byId(box, 'funnel-field-hook-aaaaaaa1-heading'); input.value = 'Neu'; input.events.input();
    assert.equal(view.dirty, true);
    await byText(box, 'Speichern').events.click();
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(sent[0][0], `/api/v1/admin/funnels/${funnel().id}?days=30`);
    assert.equal(byId(box, 'funnel-field-hook-aaaaaaa1-heading').attributes['aria-invalid'], 'true');
    assert.equal(byId(box, 'funnel-field-hook-aaaaaaa1-heading').value, 'Neu'); assert.equal(view.dirty, true);
    fail = false; byText(box, 'Speichern').events.click(); await new Promise(resolve => setImmediate(resolve));
    assert.equal(view.dirty, false); assert.equal(stored[0].version, 2); assert.match(text(box), /Gespeichert/);
    byId(box, 'funnel-field-hook-aaaaaaa1-heading').events.input(); view.discard(); assert.equal(view.dirty, false);
});
