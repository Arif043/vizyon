import { test } from 'node:test';
import assert from 'node:assert/strict';

const { externalTotals, missing, reselect, scale, syncReach, details, waitText, triggerText } = await import('../public/assets/js/dashboard/funnel-external.js');
const { edgeStat, order, totals } = await import('../public/assets/js/dashboard/funnel-flow.js');
const { issues } = await import('../public/assets/js/dashboard/funnel-rules.js');
const { addNode, addable, cuttable, removeNode, serialize } = await import('../public/assets/js/dashboard/funnel-edit.js');

const node = (id, type, settings = {}) => ({ id, type, title: id, x: 0, y: 0, settings, fixed: true });
const newsletter = { configured: true, fetchedAt: '2026-12-31T10:00:00+00:00',
    automations: [{ id: 'a1', name: 'Willkommen', status: 'active', trigger: 'new_contact', started: 100, inProgress: 10, completed: 80, failed: 0,
        emails: [{ id: 'y', wait: 0 }, { id: 'x', wait: 1440 }] }],
    mails: [{ id: 'x', subject: 'Erste', sent: 90, opened: 40, clicked: 9, unsubscribed: 1 }, { id: 'y', subject: 'Zweite', sent: 45 }] };
const funnel = () => ({ version: 1, newsletter, clicks: {}, stats: { other: { other: 20, optin: 20, thanks: 5 } },
    nodes: [node('other', 'source', { kind: 'other' }), node('optin', 'optin'), node('confirm', 'confirm'), node('thanks', 'thanks')],
    edges: [['other', 'optin'], ['optin', 'confirm'], ['confirm', 'thanks']].map(([from, to]) => ({ from, to })) });
const pairs = data => data.edges.map(edge => `${edge.from}>${edge.to}`).slice(3);
const at = (data, id) => data.nodes.find(item => item.id === id);

test('links and the automation are wired by the diagram and can be removed', () => {
    const data = funnel();
    const link = addNode(data, 'link');
    assert.match(link.id, /^l[a-f0-9]{8}$/); assert.deepEqual(pairs(data), [`thanks>${link.id}`]);
    const reach = addNode(data, 'reach');
    assert.equal(addable(data).reach, false); assert.deepEqual(pairs(data), ['thanks>reach', `reach>${link.id}`]);
    reach.settings = { automation: 'a1' }; syncReach(data);
    assert.equal(reach.title, 'Willkommen'); assert.deepEqual(data.nodes.slice(-2).map(item => [item.id, item.title]), [['r0', 'Zweite'], ['r1', 'Erste']]);
    assert.deepEqual(pairs(data), ['thanks>reach', 'reach>r0', 'r0>r1', `reach>${link.id}`]);
    assert.ok(data.edges.slice(3).every(edge => !cuttable(data, edge)));
    at(data, 'r0').x = 77;
    data.newsletter = { ...newsletter, automations: [{ ...newsletter.automations[0], emails: [{ id: 'x', wait: 0 }, { id: 'y', wait: 1440 }] }] }; syncReach(data);
    assert.equal(at(data, 'r1').x, 77, 'An e-mail keeps its place when the order changes.');
    assert.deepEqual(order(data).map(item => item.id).slice(-4), ['reach', 'r0', link.id, 'r1']);
    assert.equal(serialize(data).nodes.find(item => item.id === 'reach').settings.automation, 'a1');
    removeNode(data, reach);
    assert.deepEqual(data.nodes.filter(item => item.type === 'reachmail'), []); assert.deepEqual(pairs(data), [`thanks>${link.id}`]);
});

test('numbers, rates only where they compare, and nothing per source', () => {
    const data = funnel(); const link = addNode(data, 'link'); const reach = addNode(data, 'reach');
    data.newsletter = { ...newsletter, automations: [{ ...newsletter.automations[0], emails: [{ id: 'x', wait: 0 }, { id: 'y', wait: 1440 }] }] };
    reach.settings = { automation: 'a1' }; syncReach(data); data.clicks = { [link.id]: 4 };
    const all = totals(data); const edge = to => data.edges.find(item => item.to === to);
    assert.deepEqual(externalTotals(data), { [link.id]: 4, reach: 100, r0: 90, r1: 45 });
    assert.equal(edgeStat(data, all, edge('reach')), null); assert.equal(edgeStat(data, all, edge(link.id)), null);
    assert.equal(edgeStat(data, all, edge('r0')).rate, 90); assert.equal(edgeStat(data, all, edge('r1')).rate, 50);
    assert.equal(edgeStat(data, { ...all, r1: 200 }, edge('r1')).rate, null);
    assert.equal(scale(data, all, 'thanks'), 20); assert.equal(scale(data, all, 'reachmail'), 100);
    assert.match(details(data, at(data, 'r0')), /^sofort · 40 geöffnet · 9 geklickt · 1 abgemeldet$/);
    const traced = totals(data, 'other');
    assert.equal(traced.reach, undefined); assert.equal(edgeStat(data, traced, edge('r0')), null);
    assert.equal(missing(data, reach, { source: 'other' }), 'nicht je Quelle'); assert.equal(missing(data, reach, { source: '' }), '');
    data.newsletter = { ...newsletter, automations: [] };
    assert.equal(missing(data, reach, { source: '' }), 'noch keine Zahlen');
});

test('the automation step names what is wrong', () => {
    const data = funnel(); const reach = addNode(data, 'reach'); const found = () => issues(data).byNode.reach ?? [];
    assert.match(found()[0], /Noch keine Automation/);
    reach.settings.automation = 'gone'; assert.match(found()[0], /nicht mehr im letzten Abruf/);
    reach.settings.automation = 'a1'; assert.deepEqual(found(), []);
    data.nodes.push(node('m0', 'mail', { subject: 'x' })); data.edges.push({ from: 'thanks', to: 'm0' });
    assert.deepEqual(found(), [], 'Who sends is a setting of the funnel; the step only shows numbers.');
    const link = addNode(data, 'link'); assert.ok(issues(data).byNode[link.id].includes('Ziel fehlt.'));
});

test('a new link stays selected although the server names it', () => {
    const link = { id: 'laaaaaaaa', type: 'link', x: 5, y: 6 };
    assert.equal(reselect(link, { nodes: [{ id: 'lbbbbbbbbbbbb', type: 'link', x: 5, y: 6 }] }), 'lbbbbbbbbbbbb');
    assert.equal(reselect({ id: 'goal', type: 'goal' }, { nodes: [] }), 'goal');
});

test('waits and triggers read in German, and an automation is capped and may lack steps', () => {
    assert.deepEqual([0, 1440, 2880, 1560, 5, null, undefined].map(waitText), ['sofort', 'nach 1 Tag', 'nach 2 Tagen', 'nach 1 Tag 2 Stunden', 'nach 5 Minuten', '', '']);
    assert.equal(triggerText({ trigger: 'segment' }), 'Startet, wenn ein Kontakt in ein Segment kommt');
    assert.equal(triggerText({ trigger: 'new_contact' }), 'Startet bei jedem neuen Kontakt');
    assert.equal(triggerText({ trigger: 'other' }), '');
    const data = funnel(); const reach = addNode(data, 'reach');
    const emails = Array.from({ length: 12 }, (_, index) => ({ id: `e${index}`, wait: 60 }));
    data.newsletter = { ...newsletter, automations: [{ ...newsletter.automations[0], emails }] };
    reach.settings = { automation: 'a1' }; syncReach(data);
    assert.equal(data.nodes.filter(item => item.type === 'reachmail').length, 10);
    assert.equal(details(data, at(data, 'r0')), 'nach 1 Stunde');
    const { emails: unused, ...bare } = newsletter.automations[0];
    data.newsletter = { ...newsletter, automations: [bare] }; syncReach(data);
    assert.deepEqual(data.nodes.filter(item => item.type === 'reachmail'), []);
});
