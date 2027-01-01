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

const { renderStations } = await import('../public/assets/js/dashboard/funnel-overview.js');
const { renderGroups } = await import('../public/assets/js/dashboard/funnel-groups.js');
const { groups } = await import('../public/assets/js/dashboard/funnel-rows.js');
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

test('the stations are a list with text, decorative bars and the judgement in words', () => {
    const list = element(); renderStations(list, funnel());
    assert.equal(list.children.length, 4);
    assert.match(text(list), /Besucher\s+100\s+Eingetragen\s+8\s+8 % · Richtwert 20 %.*darunter.*Bestätigt\s+6\s+75 %/s);
    const bars = all(list).filter(item => item.tagName === 'PROGRESS');
    assert.ok(bars.every(item => item.attributes['aria-hidden'] === 'true'));
    assert.deepEqual(bars.map(item => item.attributes.value), ['100', '8', '6', '0']);
});

test('three groups link every step to its panel and mark the open one', () => {
    const data = funnel(); const found = groups(data);
    assert.deepEqual(found.map(group => group.title), ['1 · Besucher holen', '2 · Eintragen', '3 · Danach']);
    assert.deepEqual(found.flatMap(group => group.rows.map(row => row.key)), ['hooks', 'form', 'signup', 'thanks', 'goal', 'followup', 'after']);
    assert.equal(found[2].rows[1].note, '2 E-Mails · 5 haben alle erhalten');
    assert.equal(found[2].rows[0].note, 'noch kein Ziel');
    const root = element(); const added = [];
    renderGroups(root, data, { source: '', selected: 'form', hook: '', choose() {}, add: () => added.push(1) });
    const open = all(root).filter(item => item.attributes['aria-current']);
    assert.deepEqual(open.map(item => item.attributes.href), [`#funnels/${data.id}/form`]);
    assert.ok(all(root).some(item => item.attributes.href === `#funnels/${data.id}/sources`));
    byText(root, 'Aufhänger hinzufügen').events.click(); assert.equal(added.length, 1);
});

test('a traced source limits every number', () => {
    const data = funnel(); data.nodes.push(node('s1', 'source', { kind: 'link', target: 'x' }, 'LinkedIn'));
    data.stats.s1 = { s1: 7, optin: 7, confirm: 3 };
    data.hookStats = { other: { aaaaaaa1: { views: 100, requests: 8 } }, s1: { aaaaaaa1: { views: 7, requests: 3 } } };
    assert.equal(groups(data)[0].rows[0].note, 'Direkt 100 · LinkedIn 7');
    assert.equal(groups(data)[0].rows[0].extra, '11 eingetragen');
    assert.equal(groups(data, 's1')[0].rows[0].note, 'LinkedIn 7');
    const list = element(); renderStations(list, data, 's1'); assert.match(text(list), /Besucher\s+7\s/);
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
