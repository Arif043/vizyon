import { test } from 'node:test';
import assert from 'node:assert/strict';

/** A tiny DOM: enough for the result panel and the list. */
function element(tag = 'div') {
    return { tagName: tag.toUpperCase(), children: [], attributes: {}, dataset: {}, events: {}, hidden: false, textContent: '', value: '', disabled: false, className: '',
        append(...children) { this.children.push(...children); }, replaceChildren(...children) { this.children = children; },
        addEventListener(key, callback) { this.events[key] = callback; }, setAttribute(key, value) { this.attributes[key] = String(value); },
        removeAttribute(key) { delete this.attributes[key]; }, toggleAttribute() {}, contains: () => false, focus() {} };
}
globalThis.document = { createElement: element };

const { FunnelDetail } = await import('../public/assets/js/dashboard/funnels.js');
const { renderList } = await import('../public/assets/js/dashboard/funnel-list.js');
const { money, reason } = await import('../public/assets/js/dashboard/funnel-money.js');

const all = tree => [tree, ...(tree.children ?? []).filter(item => typeof item === 'object').flatMap(all)];
const text = tree => all(tree).map(item => item.textContent).join(' ');
const byId = (tree, id) => all(tree).find(item => item.id === id);
const byText = (tree, value) => all(tree).find(item => item.textContent === value);
const row = (verdict, extra = {}) => ({ cost: 600, contacts: 40, confirmed: 30, goals: 10, customers: 2, revenue: 2000, perContact: 15,
    perConfirmed: 20, perGoal: 60, cpa: 300, aov: 1000, verdict, goalOk: true, ...extra });
const economics = (verdict = 'pays', revision = 1) => ({ currency: 'EUR', revision, estimated: true, settings: { basis: 'booking', value: 1000, rate: 20 },
    costs: [], summary: row(verdict), sources: { other: row(verdict) }, hooks: { aaaaaaa1: row('few') } });
const funnel = () => ({ pages: [], id: 'a'.repeat(32), name: 'Checkliste', version: 1, published: true,
    nodes: [{ id: 'other', type: 'source', title: 'Direkt', settings: {} }, { id: 'optin', type: 'optin', settings: { hooks: [{ id: 'aaaaaaa1', name: 'Standard' }] } }],
    edges: [], stats: {}, booked: {}, clicks: {}, hookStats: {}, followUp: { sender: 'vizyon', tags: [] }, newsletter: { service: {}, automations: [], mails: [] }, emails: [], economics: economics() });
const settle = () => new Promise(resolve => setImmediate(resolve));

test('the verdict names cost per customer against revenue per customer and marks estimates', () => {
    assert.match(money(1234.5), /1\.234,50/); assert.equal(money(null), '–');
    assert.match(reason(row('pays'), economics()), /300,00.*1\.000,00.*geschätzt/);
    assert.match(reason(row('few'), economics()), /Ab 5/);
    assert.match(reason(row('loses', { customers: 0 }), economics()), /noch kein Kunde/);
    const nodes = {}; renderList(key => nodes[key] ??= element(), [funnel()], []);
    assert.match(text(nodes.rows), /Kosten 600,00.*Trägt sich/s);
});

test('the result panel shows the numbers and saves costs apart from the chain', async () => {
    const nodes = {}; const root = element(); root.querySelector = selector => nodes[selector] ??= element();
    let fail = true; const sent = []; const spent = [];
    const owner = { days: 30, editor: { parts() {}, dirty: false }, period() {}, spent: (id, value) => spent.push(value), api: { request: async (path, payload) => {
        sent.push([path, structuredClone(payload)]);
        if (fail) throw Object.assign(new Error('Bitte prüfen.'), { status: 422, fields: { 'costs.0.amount': 'Zu klein.' } });
        return { economics: { ...economics('loses', 2), costs: [{ ...payload.costs[0], id: 'b'.repeat(16), amount: 5 }] } };
    } } };
    const view = new FunnelDetail(root, owner);
    view.show({ id: funnel().id, section: '', step: 'goal' }, funnel(), {}, {});
    const box = nodes['#funnel-panel'];
    assert.match(text(box), /Schätzung.*Je Quelle.*Direkt.*Je Aufhänger.*Noch keine Kosten/s);
    assert.equal(byText(box, 'Speichern'), undefined);
    byText(box, 'Kosten hinzufügen').events.click();
    assert.equal(view.unsaved, true); assert.equal(view.dirty, false);
    const amount = byId(box, 'funnel-money-0-amount'); amount.value = '5'; amount.events.input();
    assert.equal(byId(box, 'funnel-money-0-from').type, 'date');
    byText(box, 'Kosten speichern').events.click(); await settle();
    assert.equal(sent[0][0], `/api/v1/admin/funnels/${funnel().id}/economics?days=30`);
    assert.equal(sent[0][1].revision, 1); assert.equal(sent[0][1].costs[0].amount, '5');
    assert.equal(byId(box, 'funnel-money-0-amount').attributes['aria-invalid'], 'true'); assert.equal(view.unsaved, true);
    fail = false; byText(box, 'Erneut versuchen').events.click(); await settle();
    assert.equal(view.unsaved, false); assert.equal(spent[0].revision, 2); assert.match(text(box), /Gespeichert/);
});
