import { test } from 'node:test';
import assert from 'node:assert/strict';

/** A tiny DOM: enough for text-only widgets that keep references to the nodes they build. */
function element(tag = 'div') {
    return { tagName: tag.toUpperCase(), children: [], attributes: {}, events: {}, dataset: {}, hidden: false, value: '', checked: false, textContent: '',
        append(...children) { this.children.push(...children); }, replaceChildren(...children) { this.children = children; },
        addEventListener(key, callback) { this.events[key] = callback; }, setAttribute(key, value) { this.attributes[key] = String(value); },
        removeAttribute(key) { delete this.attributes[key]; }, getAttribute(key) { return this.attributes[key] ?? null; },
        focus() { this.focused = true; }, closest() { return null; } };
}
globalThis.document = { createElement: element };
globalThis.history = { pushState() {}, replaceState() {} };
globalThis.location = { hash: '' };

const { Downloads, downloadRoute } = await import('../public/assets/js/dashboard/downloads.js');
const { ContactList } = await import('../public/assets/js/dashboard/download-contacts.js');

function area() {
    const nodes = {}; const node = element('section');
    node.querySelector = selector => { const name = /#(.+)$/.exec(selector)?.[1] ?? selector; const found = nodes[name] ??= element();
        found.querySelector ??= node.querySelector; found.querySelectorAll ??= () => []; return found; };
    return { node, nodes, get: key => node.querySelector(`#download-${key}`) };
}
const text = tree => [tree.textContent, ...(tree.children || []).map(text)].join(' ');
const step = { enabled: true, heading: 'Sollen wir sprechen?', text: '', label: 'Erstgespräch buchen', url: '/termin' };
const mails = [{ day: 0, subject: 'Willkommen', body: 'Hallo' }, { day: 2, subject: 'Der Fehler', body: 'Text' }];
const offer = { id: 'a'.repeat(32), title: 'Checkliste', description: '', requiresEmail: true, consentText: 'Hinweis', newsletterText: 'Ja', file: { name: 'liste.pdf', size: 2048 },
    published: true, locale: 'de-DE', downloads: 0, version: 3, nextStep: step, series: { enabled: true, stopOnBooking: true, mails } };
const base = { offers: [offer], locales: ['de-DE'], defaultLocale: 'de-DE', mail: { configured: true, origin: true }, extensions: ['pdf'], maxBytes: 1024, pages: { available: true } };
const { canConnect, issues, nodeOf, targets } = await import('../public/assets/js/dashboard/funnel-rules.js');
const { bottleneck, bySource, edgeStat, order, totals } = await import('../public/assets/js/dashboard/funnel-flow.js');
const { addNode, addable, change, cuttable, removeNode, serialize } = await import('../public/assets/js/dashboard/funnel-edit.js');

const node = (id, type, settings = {}, fixed = true) => ({ id, type, title: id, x: 0, y: 0, settings, fixed });
const funnel = () => ({ id: offer.id, name: 'Checkliste', version: 3,
    nodes: [node('other', 'source', { kind: 'other' }), node('s1', 'source', { kind: 'link', target: 'linkedin' }, false), node('magnet', 'magnet'), node('optin', 'optin'), node('confirm', 'confirm'),
        node('thanks', 'thanks'), node('goal', 'goal', { url: '/termin' }, false), node('m0', 'mail', { day: 0, subject: 'Willkommen', body: 'Hallo' }, false), node('m1', 'mail', { day: 2, subject: 'Der Fehler', body: 'Text' }, false)],
    edges: [['other', 'optin'], ['s1', 'optin'], ['magnet', 'optin'], ['optin', 'confirm'], ['confirm', 'thanks'], ['thanks', 'goal'], ['thanks', 'm0'], ['m0', 'm1']].map(([from, to]) => ({ from, to })),
    stats: { other: { other: 100, optin: 100, confirm: 8, thanks: 6, goal: 1, m0: 6, m1: 5 }, s1: { s1: 100, optin: 100, confirm: 12, thanks: 9, goal: 2, m0: 9, m1: 9 } }, booked: { s1: 1 }, test: null });

test('the form hands next step, follow-up e-mails and the split-test texts back unchanged', async () => {
    const page = area(); const ui = new Downloads(page.node, { request: async () => ({ ...base, offers: [{ ...offer, page: { enabled: true, path: '/liste', headingB: 'Zweite', introB: 'B' } }] }) });
    await ui.load(`#downloads/${offer.id}`);
    const payload = ui.offers.payload(); assert.deepEqual(payload.nextStep, step); assert.deepEqual(payload.series, { enabled: true, stopOnBooking: true, mails });
    assert.equal(payload.page.headingB, 'Zweite'); assert.equal(payload.page.introB, 'B');
    await ui.load('#downloads/new'); assert.deepEqual(ui.offers.payload().series, { enabled: false, stopOnBooking: true, mails: [] }); assert.equal(ui.offers.payload().nextStep.enabled, false);
});

test('the area opens on the funnels and keeps the lead magnets and contacts as tabs', async () => {
    assert.deepEqual(downloadRoute('#downloads'), { tab: 'funnels', id: '' }); assert.deepEqual(downloadRoute('#downloads/funnel'), { tab: 'funnels', id: '' });
    const page = area(); const paths = []; const ui = new Downloads(page.node, { request: async path => { paths.push(path); if (path.includes('/funnels')) throw Object.assign(new Error('Serverfehler'), { status: 500 }); return base; } });
    await ui.load('#downloads');
    assert.equal(paths[1], '/api/v1/admin/funnels?days=30'); assert.equal(page.get('funnels').hidden, false); assert.equal(page.get('offers').hidden, true);
    assert.equal(page.get('tab-funnels').attributes['aria-current'], 'page');
    assert.equal(page.nodes['funnel-error'].hidden, false, 'A failed load offers a retry.'); assert.equal(page.nodes['funnel-error-message'].textContent, 'Serverfehler');
});

test('only sensible connections are possible and missing parts are named', () => {
    const data = funnel(); const at = id => nodeOf(data, id);
    assert.equal(canConnect(data, at('m1'), at('goal')), false, 'An e-mail leads to e-mails only.'); assert.equal(canConnect(data, at('thanks'), at('optin')), false);
    assert.equal(canConnect(data, at('m1'), at('m0')), false, 'No circles.'); assert.equal(canConnect(data, at('optin'), at('goal')), false);
    const mail = addNode(data, 'mail'); assert.equal(mail.id, 'm2'); assert.equal(mail.settings.day, 4); assert.equal(mail.title, 'Tag 4: ohne Betreff');
    assert.deepEqual(targets(data, at('m1')).map(item => item.id), ['m2']); assert.deepEqual(targets(data, at('thanks')), [], 'The thank-you page has its goal and its first e-mail.');
    assert.deepEqual(issues(data).byNode.m2, ['Nicht verbunden: Diese E-Mail wird nicht gesendet.', 'Betreff fehlt.']);
    data.edges = data.edges.filter(edge => edge.to !== 'goal');
    assert.match(issues(data).byNode.thanks[0], /Kein Angebot/); assert.match(issues(data).byNode.goal[0], /Nicht verbunden/);
    assert.deepEqual(issues(data, { 'goal.url': 'Bitte einen Pfad angeben.', graph: 'Zu viele E-Mails.' }).global, ['Zu viele E-Mails.']);
    assert.ok(issues(data, { 'goal.url': 'Bitte einen Pfad angeben.' }).byNode.goal.includes('Bitte einen Pfad angeben.'));
});

test('every step and connection has its numbers, per source and in total', () => {
    const data = funnel(); const all = totals(data); const edge = (from, to) => data.edges.find(item => item.from === from && item.to === to);
    assert.equal(all.optin, 200); assert.equal(totals(data, 's1').confirm, 12);
    assert.deepEqual(edgeStat(data, all, edge('optin', 'confirm')), { count: 20, rate: 10, lost: 180, benchmark: 20, before: 200 });
    assert.equal(edgeStat(data, all, edge('s1', 'optin')).count, 100); assert.equal(edgeStat(data, all, edge('magnet', 'optin')), null);
    assert.equal(bottleneck(data, all), 'optin>confirm'); assert.equal(bottleneck(data, totals(data, 'other')), 'optin>confirm');
    data.stats.other = { other: 20, optin: 20, confirm: 1 }; assert.equal(bottleneck(data, totals(data, 'other')), '', 'Too few people for a verdict.');
    assert.deepEqual(bySource(data, 'thanks').map(row => [row.id, row.count, row.visitors]), [['other', 0, 20], ['s1', 9, 100]]);
    assert.deepEqual(order(data).map(item => item.id).slice(-5), ['confirm', 'thanks', 'goal', 'm0', 'm1']);
});

test('steps are added, changed, removed and sent as the server reads them', () => {
    const data = funnel();
    assert.deepEqual(addable(data), { source: true, mail: true, goal: false, link: true, reach: true });
    const source = addNode(data, 'source', () => 0.5); assert.equal(source.id, 's7fffffff'); assert.ok(data.edges.some(edge => edge.from === source.id && edge.to === 'optin'), 'A source is wired at once.');
    change(nodeOf(data, 'm0'), 'day', ''); assert.equal(nodeOf(data, 'm0').settings.day, null, 'An emptied day is no day 0.');
    change(nodeOf(data, 'm0'), 'subject', 'Neu'); change(nodeOf(data, 'm0'), 'day', '3'); assert.equal(nodeOf(data, 'm0').title, 'Tag 3: Neu');
    assert.equal(removeNode(data, nodeOf(data, 'optin')), false, 'Fixed steps stay.'); assert.equal(removeNode(data, nodeOf(data, 'm0')), true);
    assert.equal(data.edges.some(edge => edge.from === 'm0' || edge.to === 'm0'), false);
    assert.equal(cuttable(data, { from: 'thanks', to: 'goal' }), true); assert.equal(cuttable(data, { from: 'optin', to: 'confirm' }), false);
    const sent = serialize(data); assert.equal(sent.version, 3); assert.deepEqual(Object.keys(sent.nodes[0]), ['id', 'type', 'title', 'x', 'y', 'settings']); assert.equal('stats' in sent, false);
    removeNode(data, nodeOf(data, 'goal')); assert.equal(addable(data).goal, true);
});

test('the contact list shows origin, funnel progress and unsubscribed contacts', () => {
    const nodes = {}; const get = key => nodes[key] ??= element(); const list = new ContactList({ get, api: { basePath: '' } });
    const contact = { id: 1, email: 'a@example.org', offerTitle: 'Checkliste', offerId: 'x', confirmed: true, newsletter: true, newsletterRequested: true, requestedAt: '2026-12-01T10:00:00+00:00',
        source: 'linkedin', campaign: 'q1', entryPath: '/de/blog/a', nextStepAt: '2026-12-02T10:00:00+00:00', bookedAt: null, unsubscribedAt: null, series: { sent: 2, nextAt: null } };
    const cells = () => { list.render({ contacts: [contact], total: 1, offset: 0, limit: 50, reach: false }); return get('contact-rows').children[0].children; };
    assert.equal(cells()[5].textContent, 'linkedin · q1 · /de/blog/a'); assert.equal(cells()[3].textContent, 'Ja, 2 Follow-up-E-Mails'); assert.match(text(cells()[2]), /Weitergeklickt/);
    Object.assign(contact, { bookedAt: '2026-12-03T10:00:00+00:00', unsubscribedAt: '2026-12-04T10:00:00+00:00', newsletter: false, source: '', campaign: '', entryPath: '' });
    assert.match(text(cells()[2]), /Termin gebucht/); assert.equal(cells()[3].textContent, 'Abgemeldet, 2 Follow-up-E-Mails'); assert.equal(cells()[5].textContent, '–');
});
