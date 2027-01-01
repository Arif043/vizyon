import { test } from 'node:test';
import assert from 'node:assert/strict';

/** A tiny DOM: enough for widgets that only build nodes and listen to them. */
function element(tag = 'div') {
    return { tagName: tag.toUpperCase(), children: [], attributes: {}, dataset: {}, events: {}, hidden: false, textContent: '', value: '', checked: false, disabled: false,
        append(...children) { this.children.push(...children); }, replaceChildren(...children) { this.children = children; },
        addEventListener(key, callback) { this.events[key] = callback; }, setAttribute(key, value) { this.attributes[key] = String(value); }, contains: () => false };
}
globalThis.document = { createElement: element };
const { FollowUpPanel, everyContact, followUpIssues, tagNames } = await import('../public/assets/js/dashboard/funnel-followup.js');
const { issues, typeLabel } = await import('../public/assets/js/dashboard/funnel-rules.js');
const { serialize } = await import('../public/assets/js/dashboard/funnel-edit.js');

const all = tree => [tree, ...(tree.children ?? []).filter(item => typeof item === 'object').flatMap(all)];
const text = tree => all(tree).map(item => item.textContent).join(' ');
const byId = (tree, id) => all(tree).find(item => item.id === id);
const service = { name: 'Hostinger Reach', configured: true, tags: true };
const funnel = (followUp = {}, newsletter = {}) => ({ version: 1, edges: [{ from: 'thanks', to: 'm0' }],
    nodes: [{ id: 'thanks', type: 'thanks', title: '', settings: {} }, { id: 'm0', type: 'mail', title: '', settings: { subject: 'Eins' } }, { id: 'reach', type: 'reach', title: '', settings: { automation: 'a' } }],
    followUp: { sender: 'vizyon', tags: [], consent: true, ...followUp }, newsletter: { service, tags: ['Kunden'], automations: [], mails: [], ...newsletter } });

test('the sender is chosen with the name of the provider and tags are picked or typed', () => {
    const root = element(); const changes = [];
    const panel = new FollowUpPanel(root, (key, value) => changes.push([key, value]));
    panel.render(funnel({ tags: ['Neu'] }));
    assert.match(text(root), /Follow-up verschickt Vizyon/);
    assert.match(text(root), /Follow-up verschickt der Newsletter-Dienst \(Hostinger Reach\)/);
    byId(root, 'funnel-sender-newsletter').events.change();
    const box = byId(root, 'funnel-tag-0'); box.checked = true; box.events.change();
    const input = byId(root, 'funnel-tags'); input.value = ' A ,, a, B '; input.events.change();
    assert.deepEqual(changes, [['sender', 'newsletter'], ['tags', ['Neu', 'Kunden']], ['tags', ['a', 'B']]]);
    assert.deepEqual(tagNames(''), []);
});

test('a service that is not set up cannot be chosen, and server messages show', () => {
    const root = element(); const panel = new FollowUpPanel(root, () => {});
    panel.render(funnel({}, { service: { ...service, configured: false } }), { 'followUp.tags': 'Höchstens 5 Tags.' });
    assert.equal(byId(root, 'funnel-sender-newsletter').disabled, true);
    assert.match(text(root), /nicht eingerichtet/);
    assert.match(text(root), /Höchstens 5 Tags/);
    assert.equal(byId(root, 'funnel-tags').attributes['aria-invalid'], 'true');
});

test('drafts are marked, problems are named and the setting is saved', () => {
    const own = funnel(); const handed = funnel({ sender: 'newsletter' });
    assert.equal(typeLabel(own, own.nodes[1]), 'Follow-up-E-Mail');
    assert.equal(typeLabel(handed, handed.nodes[1]), 'Follow-up-E-Mail · Entwurf');
    assert.equal(issues(own).byNode.reach?.some(line => /beide/.test(line)) ?? false, false);
    assert.deepEqual(followUpIssues(own), []);
    assert.match(issues(handed).global.join(' '), /Ohne Tag/);
    const broken = funnel({ sender: 'newsletter', tags: ['x'], consent: false }, { service: { ...service, configured: false } });
    assert.match(followUpIssues(broken).join(' '), /nicht eingerichtet.*Newsletter-Einwilligung/s);
    assert.match(followUpIssues(funnel({ tags: ['x'] }, { service: { ...service, tags: false } })).join(' '), /pausiert/);
    assert.deepEqual(serialize(handed).followUp, { sender: 'newsletter', tags: [] });
    assert.equal('followUp' in serialize({ version: 1, nodes: [], edges: [] }), false);
});

test('an active automation for every new contact is named as a warning', () => {
    const automations = [{ id: 'a', name: 'Begrüßung', status: 'active', trigger: 'new_contact' },
        { id: 'b', name: 'Pausiert', status: 'paused', trigger: 'new_contact' }, { id: 'c', name: 'Segment', status: 'active', trigger: 'segment' }];
    const root = element(); new FollowUpPanel(root, () => {}).render(funnel({}, { automations }));
    assert.match(text(root), /zusätzlich die Automation „Begrüßung“/);
    assert.doesNotMatch(text(root), /Pausiert|„Segment“/);
    assert.deepEqual(everyContact(funnel({ consent: false }, { automations })), []);
    assert.deepEqual(everyContact(funnel({}, { automations, service: { ...service, configured: false } })), []);
});
