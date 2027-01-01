import { test } from 'node:test';
import assert from 'node:assert/strict';

const { bottleneck, totals, transition } = await import('../public/assets/js/dashboard/funnel-flow.js');
const model = await import('../public/assets/js/dashboard/funnel-model.js');
const { everyContact, followUpIssues, issues, panelOf, tagNames } = await import('../public/assets/js/dashboard/funnel-issues.js');
const { waitText, triggerText } = await import('../public/assets/js/dashboard/funnel-external.js');

const node = (id, type, settings = {}) => ({ id, type, title: id, x: 0, y: 0, settings });
const service = { name: 'Hostinger Reach', configured: true, tags: true };
const funnel = () => ({ id: 'a'.repeat(32), version: 3, followUp: { sender: 'vizyon', tags: [], consent: true }, newsletter: { service, automations: [], mails: [] },
    nodes: [node('other', 'source', { kind: 'other' }), node('optin', 'optin'), node('welcome', 'welcome'), node('confirm', 'confirm'), node('thanks', 'thanks', { heading: 'H', label: 'L' }),
        node('goal', 'goal', { url: '/termin' }), node('m0', 'mail', { day: 0, subject: 'Eins', body: 'a' }), node('m1', 'mail', { day: 2, subject: 'Zwei', body: 'b' }), node('m2', 'mail', { day: 0, subject: 'Lose', body: '' })],
    edges: [['other', 'optin'], ['optin', 'welcome'], ['optin', 'confirm'], ['confirm', 'thanks'], ['thanks', 'goal'], ['thanks', 'm0'], ['m0', 'm1']].map(([from, to]) => ({ from, to })),
    stats: { other: { other: 100, optin: 100, confirm: 8, thanks: 6, goal: 1 }, s1: { s1: 100, optin: 100, confirm: 12, thanks: 9 } } });

test('numbers per source and in total, with the weakest transition', () => {
    const data = funnel(); const all = totals(data);
    assert.equal(all.optin, 200); assert.equal(totals(data, 's1').confirm, 12);
    assert.deepEqual(transition(all, 'optin', 'confirm'), { before: 200, count: 20, rate: 10, lost: 180, benchmark: 20 });
    assert.equal(transition({}, 'optin', 'confirm').rate, null);
    assert.equal(bottleneck(all, true), 'optin>confirm');
    assert.equal(bottleneck({ optin: 20, confirm: 1 }, true), '', 'Too few people for a verdict.');
    assert.equal(bottleneck({ optin: 100, confirm: 50, thanks: 40, goal: 1 }, false), '', 'Without a goal nothing is judged behind the thank-you page.');
});

test('e-mails are the chain behind the thank-you page; drafts stay unconnected', () => {
    const data = funnel();
    const { sent, drafts } = model.mails(data);
    assert.deepEqual([sent.map(mail => mail.subject), drafts.map(mail => mail.subject)], [['Eins', 'Zwei'], ['Lose']]);
    const moved = model.moveMail(sent, 1, -1);
    assert.deepEqual(moved.map(mail => [mail.day, mail.subject]), [[0, 'Zwei'], [2, 'Eins']], 'Days stay in ascending order.');
    assert.equal(model.nextDay(sent), 4);
    model.putMails(data, [...moved, drafts[0]], []);
    assert.deepEqual(data.edges.filter(edge => /^m/.test(edge.to)).map(edge => `${edge.from}>${edge.to}`), ['thanks>m0', 'm0>m1', 'm1>m2']);
    model.putMails(data, [], moved);
    assert.equal(data.edges.some(edge => /^m/.test(edge.to)), false); assert.equal(model.mails(data).drafts.length, 2);
});

test('the goal switches on with address, heading and button, and off without address', () => {
    const data = funnel(); model.removeStep(data, 'goal'); model.nodeOf(data, 'thanks').settings = { heading: '', label: '' };
    model.setGoal(data, 'url', '/termin');
    assert.equal(model.offersGoal(data), false);
    assert.match(issues(data).find(item => item.step === 'thanks').text, /noch nicht aktiv/);
    model.nodeOf(data, 'thanks').settings = { heading: 'H', label: 'L' }; model.syncGoal(data);
    assert.equal(model.offersGoal(data), true);
    model.setGoal(data, 'url', ''); assert.equal(model.offersGoal(data), false); assert.equal(model.nodeOf(data, 'goal'), null);
});

test('sources, links and the automation are added, removed and sent as the server reads them', () => {
    const data = funnel();
    const source = model.addSource(data, () => 0.5); assert.equal(source.id, 's7fffffff');
    assert.ok(data.edges.some(edge => edge.from === source.id && edge.to === 'optin'));
    const link = model.addLink(data, () => 0.25); assert.match(link.id, /^l[a-f0-9]{8}$/);
    model.setAutomation(data, 'a1'); data.nodes.push(node('r0', 'reachmail', { mail: 'x' })); data.edges.push({ from: 'reach', to: 'r0' });
    const sent = model.serialize(data);
    assert.equal(sent.version, 3); assert.deepEqual(sent.followUp, { sender: 'vizyon', tags: [] });
    assert.deepEqual(Object.keys(sent.nodes[0]), ['id', 'type', 'title', 'x', 'y', 'settings']);
    assert.equal(sent.nodes.some(item => item.type === 'reachmail'), false); assert.equal(sent.edges.some(edge => edge.to === 'r0'), false);
    model.removeStep(data, source.id); model.setAutomation(data, '');
    assert.equal(data.edges.some(edge => edge.from === source.id), false); assert.equal(model.nodeOf(data, 'reach'), null);
});

test('problems name the panel that solves them', () => {
    assert.deepEqual(['s1a2b3c4d.target', 'optin.heading', 'm1.day', 'reach.automation', 'goal.url', 'followUp.tags', 'graph'].map(panelOf),
        ['sources', 'form', 'followup', 'followup', 'goal', 'shipping', '']);
    const data = funnel(); model.addLink(data, () => 0.1);
    const found = issues(data, { 'm1.subject': 'Bitte ausfüllen.' });
    assert.deepEqual(found.map(item => item.step), ['followup', 'followup', 'followup']);
    assert.match(found.map(item => item.text).join(' '), /1 Entwurf wird nicht gesendet.*fehlt das Ziel/);
    data.followUp.consent = false; assert.match(issues(data).map(item => item.text).join(' '), /niemand die E-Mails/);
});

test('the handover names what keeps it from working and warns about automations for every contact', () => {
    const data = funnel();
    assert.deepEqual(followUpIssues(data), []);
    data.followUp = { sender: 'newsletter', tags: [], consent: true };
    assert.match(followUpIssues(data).join(' '), /Ohne Tag/);
    Object.assign(data, { followUp: { sender: 'newsletter', tags: ['x'], consent: false }, newsletter: { service: { ...service, configured: false } } });
    assert.match(followUpIssues(data).join(' '), /nicht eingerichtet.*Newsletter-Einwilligung/s);
    data.newsletter = { service: { ...service, tags: false } };
    assert.match(followUpIssues(data).join(' '), /pausiert/);
    const automations = [{ id: 'a', status: 'active', trigger: 'new_contact' }, { id: 'b', status: 'paused', trigger: 'new_contact' }, { id: 'c', status: 'active', trigger: 'segment' }];
    assert.deepEqual(everyContact({ followUp: { consent: true }, newsletter: { service, automations } }).map(item => item.id), ['a']);
    assert.deepEqual(everyContact({ followUp: { consent: false }, newsletter: { service, automations } }), []);
    assert.deepEqual(tagNames(' A ,, a, B '), ['a', 'B']);
});

test('waits and triggers read in German', () => {
    assert.deepEqual([0, 1440, 1560, 5, null].map(waitText), ['sofort', 'nach 1 Tag', 'nach 1 Tag 2 Stunden', 'nach 5 Minuten', '']);
    assert.equal(triggerText({ trigger: 'segment' }), 'Startet, wenn ein Kontakt in ein Segment kommt');
    assert.equal(triggerText({ trigger: 'other' }), '');
});
