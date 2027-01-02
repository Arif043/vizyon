/** The one funnel page: which fields a Baustein has and how one button saves page, draft and form. */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import './Feature/Funnel/dom.mjs';

const { sectionsOf } = await import('../public/assets/js/dashboard/funnel-sections.js');
const { FunnelSave } = await import('../public/assets/js/dashboard/funnel-save.js');

const titles = (funnel, key) => sectionsOf(funnel, key).panels.map(([title]) => title);

test('each Baustein has its panels and parts of the form, and no settings area is left', () => {
    const entry = ['Varianten-Vergleich', 'Varianten', 'Quellen und Links'];
    assert.deepEqual(titles({}, 'optin'), entry);
    assert.deepEqual(titles({ sale: true }, 'sales'), ['Produkt und Bestellung', ...entry]);
    assert.deepEqual(sectionsOf({}, 'optin').form, ['file', 'preview', 'content', 'access']);
    assert.deepEqual(sectionsOf({ newsletterOnly: true }, 'optin').form, ['content', 'preview', 'access']);
    assert.deepEqual(sectionsOf({ sale: true }, 'sales').form, ['content', 'preview', 'access']);
    assert.deepEqual(titles({}, 'confirm'), ['E-Mail', 'Angebot auf der Dankeseite']);
    assert.deepEqual(titles({}, 'followup'), ['E-Mails', 'Versand']);
    assert.deepEqual(titles({}, 'goal'), ['Ziel', 'Danach', 'Wertleiter', 'Kosten und Ergebnis']);
});

/** A view whose page, draft and form all hold changes. */
function view(answer) {
    const sent = []; const seen = { reports: [], errors: {}, refreshed: 0 };
    const state = {
        draft: { id: 'x', version: 1, nodes: [], edges: [] }, version: 1, dirty: true,
        editor: { dirty: true, role: 'optin', payload: version => ({ version, path: '/a' }), errors: fields => { seen.errors.page = fields; } },
        form: { dirty: true, payload: version => ({ version }), errors: fields => { seen.errors.form = fields; } },
        owner: { days: 30, api: { request: async (path, body) => { sent.push([path, body.version]); return answer(path, sent.length); } } },
        stored(version) { state.version = version; }, working() {}, rejected: fields => { seen.errors.draft = fields; },
        report: (text, failed) => seen.reports.push([text, failed]), refresh: async () => { seen.refreshed += 1; },
    };
    return { state, sent, seen };
}
const answer = (path, number) => ({ funnel: { version: number + 1 }, funnels: [{ id: 'x', version: number + 1 }] });

test('one save stores page, draft and form one after the other with the newest version', async () => {
    const { state, sent, seen } = view(answer);
    assert.equal(await new FunnelSave(state).save(), true);
    assert.deepEqual(sent, [['/api/v1/admin/funnels/x/pages/optin?days=30', 1], ['/api/v1/admin/funnels/x?days=30', 2], ['/api/v1/admin/funnels/settings/x', 3]]);
    assert.deepEqual([state.editor.dirty, state.dirty, state.form.dirty, seen.refreshed], [false, false, false, 1]);
});

test('a refused part keeps its changes, shows its field errors and reloads what was stored before', async () => {
    const { state, seen } = view((path, number) => {
        if (number === 2) throw Object.assign(new Error('Bitte prüfen.'), { status: 422, fields: { 'goal.url': 'Ungültig.' } });
        return answer(path, number);
    });
    assert.equal(await new FunnelSave(state).save(), false);
    assert.deepEqual(seen.errors, { draft: { 'goal.url': 'Ungültig.' } });
    assert.deepEqual([state.editor.dirty, state.dirty, state.form.dirty, seen.refreshed], [false, true, true, 1]);
    assert.deepEqual(seen.reports.at(-1), ['Bitte prüfen.', true]);
});

test('deviations of a new variant are stored after the funnel knows it', async () => {
    const { state, sent } = view(answer);
    state.editor.needsDraft = true;
    await new FunnelSave(state).save();
    assert.deepEqual(sent.map(([path]) => path.split('?')[0].split('/x')[1]), ['', '/pages/optin', '']);
});

test('a conflict asks for a reload', async () => {
    const { state, seen } = view(() => { throw Object.assign(new Error('Inzwischen geändert.'), { status: 409 }); });
    await new FunnelSave(state).save();
    assert.match(seen.reports.at(-1)[0], /Lade die Seite neu/); assert.equal(seen.refreshed, 0);
});
