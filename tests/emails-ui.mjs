/** The area "E-Mails": routes, list, read-only service view and the controls of a funnel that pick e-mails and pages. */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { element } from './Feature/Email/element.mjs';
import { emailRoute } from '../public/assets/js/dashboard/emails.js';
import { usageText } from '../public/assets/js/dashboard/emails-editor.js';
import { renderList, renderService } from '../public/assets/js/dashboard/emails-views.js';
import { pagePart } from '../public/assets/js/dashboard/funnel-panel-pages.js';

globalThis.document = { createElement: element };
const all = tree => [tree, ...(tree.children ?? []).filter(item => typeof item === 'object').flatMap(all)];
const text = tree => all(tree).map(item => item.textContent).join(' ');

test('hashes lead to the views of the area, unknown ones to the list', () => {
    const id = 'a'.repeat(32);
    assert.deepEqual(emailRoute('#emails'), { view: 'list', id: '' });
    assert.deepEqual(emailRoute('#emails/new'), { view: 'editor', id: 'new' });
    assert.deepEqual(emailRoute(`#emails/${id}`), { view: 'editor', id });
    for (const view of ['system', 'sending', 'service']) assert.equal(emailRoute(`#emails/${view}`).view, view);
    assert.equal(emailRoute('#emails/unknown').view, 'list');
});

test('the list names where an e-mail is used and shows an empty state', () => {
    const nodes = {}; const root = { querySelector: key => nodes[key] ??= element() };
    renderList(root, [{ id: 'x', name: 'Willkommen', subject: 'Hallo', usedIn: [{ name: 'Checkliste', draft: false }] }]);
    assert.match(text(nodes['#emails-rows']), /Willkommen.*Hallo.*Checkliste/s);
    assert.equal(nodes['#emails-empty'].hidden, true);
    renderList(root, []);
    assert.equal(nodes['#emails-empty'].hidden, false);
    assert.equal(usageText([]), 'Wird noch nirgends verwendet.');
    assert.match(usageText([{ name: 'Kurs', draft: true }]), /Kurs \(Entwurf\)/);
});

test('the newsletter service is read-only and explains what is missing', () => {
    const box = element();
    renderService(box, { name: 'Reach', configured: false });
    assert.match(text(box), /nicht eingerichtet/);
    renderService(box, { name: 'Reach', configured: true, fetchedAt: '2026-12-31T10:00:00+00:00',
        automations: [{ id: 'a', name: 'Start', emails: [{ id: 'm', wait: 0 }] }], mails: [{ id: 'm', subject: 'Hallo', sent: 3 }] });
    assert.match(text(box), /Start.*Hallo.*3 gesendet/s);
});

test('a page step offers the pages of Inhalt and links to the chosen one', () => {
    const funnel = { nodes: [{ id: 'thanks', settings: {} }], pageChoices: [{ key: 'danke', label: 'Danke', path: '/danke' }] };
    const ctx = { funnel, errors: {}, edit: change => change() };
    let view = element(); view.append(...pagePart(ctx, 'thanks'));
    assert.match(text(view), /Eingebaute Seite.*Danke \(\/danke\)/s);
    const select = all(view).find(item => item.id === 'funnel-field-thanks-page');
    select.value = 'danke'; select.events.change();
    assert.equal(funnel.nodes[0].settings.page, 'danke');
    view = element(); view.append(...pagePart(ctx, 'thanks'));
    assert.equal(all(view).find(item => item.textContent === 'Seite bearbeiten').attributes.href, '#content/danke');
});
