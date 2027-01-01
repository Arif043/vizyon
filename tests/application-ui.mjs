import { bausteine } from '../public/assets/js/dashboard/funnel-path.js';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { element, find, root } from './Feature/Funnel/dom.mjs';

globalThis.document.activeElement = null;
const { ApplicationForm } = await import('../public/assets/js/applications/public.js');
const { stations } = await import('../public/assets/js/dashboard/funnel-stations.js');
const { serialize } = await import('../public/assets/js/dashboard/funnel-model.js');
const { APPLICATION_PANELS } = await import('../public/assets/js/dashboard/funnel-panel-application.js');
const { load } = await import('../public/assets/js/dashboard/funnel-panel-applications.js');
const { funnelRoute } = await import('../public/assets/js/dashboard/funnel-routes.js');

const id = 'a'.repeat(32);
const form = { id, title: 'Projekt', consentText: 'Hinweis', questions: [{ id: 'aaaa0001', label: 'Budget', kind: 'number', required: true, options: [] }] };
const page = api => {
    const area = root('application-part'); area.node.dataset.funnel = id;
    return { area, view: new ApplicationForm(area.node, api, { search: '', assign() {} }) };
};
const text = tree => [tree.textContent, ...(tree.children ?? []).map(text)].join(' ');

test('the application form shows error with retry, then the questions, then what comes next', async () => {
    let fail = true;
    const { area, view } = page({ request: async (path, payload) => {
        if (fail) { fail = false; throw { status: 500, message: 'Kaputt.' }; }
        return payload ? { outcome: 'rejected', heading: 'Danke', text: 'Leider nein.' } : form;
    } });
    await view.load();
    assert.equal(area.get('error').hidden, false); assert.equal(area.get('retry').hidden, false);
    await view.load();
    assert.equal(area.get('form').hidden, false); assert.ok(view.controls['answers.aaaa0001']);
    await view.submit();
    assert.equal(area.get('form').hidden, true); assert.match(text(area.get('result')), /Leider nein/);
});

test('a funnel without an application shows the empty state', async () => {
    const { area, view } = page({ request: async () => { throw { status: 404, message: 'weg' }; } });
    await view.load();
    assert.equal(area.get('empty').hidden, false);
});

const funnel = () => ({ id, name: 'Projekt', version: 1, pages: [{ role: 'apply', path: '/bewerbung', missing: [] }], nodes: [{ id: 'optin', type: 'optin', title: '', settings: { hooks: [{ id: 'aaaaaaa1', name: 'Standard' }] } }], edges: [], stats: { other: { applied: 2, qualified: 1, apply: 10 } }, booked: { other: 1 }, clicks: {},
    application: { questions: [{ id: 'aaaa0001', label: 'Budget', kind: 'number', required: true, options: [], fit: [], min: 2000, max: null }], won: { other: 1 }, services: [], appointments: true, unfitBooks: false, service: 0, pages: {} } });

test('an application funnel counts applications up to the won ones and has its own rows', () => {
    const list = stations(funnel());
    assert.deepEqual(list.map(item => item.key), ['visitors', 'confirm', 'thanks', 'applied', 'qualified', 'booked', 'won']);
    assert.deepEqual(list.slice(3).map(item => item.count), [2, 1, 1, 1]);
    const path = bausteine(funnel());
    assert.deepEqual(path.map(item => item.key), ['hooks', 'optin', 'confirm', 'apply', 'followup', 'goal']);
    assert.equal(path[1].name, 'Fallstudie mit Formular');
    assert.deepEqual([path[5].figure.key, path[5].figure.count], ['won', 1]);
    assert.equal(funnelRoute(`#funnels/${id}/apply`).step, 'apply');
});

test('saving sends the application settings without the server numbers', () => {
    const sent = serialize(funnel()).application;
    assert.equal(sent.questions.length, 1); assert.equal(sent.won, undefined); assert.equal(sent.services, undefined);
});

test('the question editor adds questions and the list of applications handles error and empty', async () => {
    const data = funnel(); const ctx = { funnel: data, errors: {}, edit: change => change(), api: {} };
    const parts = APPLICATION_PANELS.apply[1](ctx);
    const add = parts.map(part => find(part, item => item.textContent === 'Frage hinzufügen')).find(Boolean);
    add.events.click();
    assert.equal(data.application.questions.length, 2);
    const box = element();
    await load({ ...ctx, api: { request: async () => { throw { message: 'Nicht erreichbar.' }; } } }, box);
    assert.match(text(box), /Nicht erreichbar.*Erneut versuchen/);
    await load({ ...ctx, api: { request: async () => ({ applications: [] }) } }, box);
    assert.match(text(box), /Noch keine Bewerbung/);
});
