import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { fixture } from './Feature/Content/ui-fixture.mjs';

const base = new URL('../public/assets/js/dashboard/', import.meta.url);
async function inline(file) {
    const url = new URL(file, base); let source = await readFile(url, 'utf8');
    for (const match of [...source.matchAll(/from '(\.{1,2}\/[^']+)'/g)]) source = source.replace(`'${match[1]}'`, JSON.stringify(await inline(new URL(match[1], url))));
    return `data:text/javascript;base64,${Buffer.from(source).toString('base64')}`;
}
const { GeneralContent } = await import(await inline('general-content.js'));
const data = () => ({ schemaHash: 'hash', locale: 'de-DE', canEdit: true, values: { version: 0 }, media: [],
    definitions: { contact: { type: 'container', label: 'Kontaktdaten', order: 0,
        elements: { email: { type: 'text', label: 'Kontakt-E-Mail', order: 0, validation: { format: 'email' } } } } },
    elements: { contact: { id: 'contact1', elements: { email: 'kontakt@example.test' } } } });
function setup(request) {
    const state = fixture(request); const ui = new GeneralContent(state.root, state.api, locale => { state.api.contentLocale = locale; });
    return { ...state, ui };
}

test('custom general fields expose loading, configured controls, errors with retry and empty states', async () => {
    let finish; const { ui, nodes, api } = setup(() => new Promise(resolve => { finish = resolve; }));
    const loading = ui.load(); assert.equal(nodes['general-content-loading'].hidden, false);
    finish(data()); await loading;
    assert.equal(nodes['general-content-form'].hidden, false);
    assert.equal(ui.elements.state.contact.instances[0].fields.email.value, 'kontakt@example.test');
    api.request = async () => { throw new Error('Verbindung fehlt'); }; await ui.load(true);
    assert.equal(nodes['general-content-error'].hidden, false); assert.equal(nodes['general-content-retry'].hidden, false);
    api.request = async () => ({ ...data(), definitions: {}, elements: {} }); await ui.retry();
    assert.equal(nodes['general-content-empty'].hidden, false); assert.equal(nodes['general-content-form'].hidden, true);
});

test('general element saves validate before AJAX and preserve errors and drafts until success', async () => {
    const { ui, nodes, api } = setup(async () => data()); await ui.load();
    const email = ui.elements.state.contact.instances[0].fields.email;
    const input = ui.elements.controls.values().next().value.input;
    input.value = 'not-email'; input.events.input(); let calls = 0; api.request = async () => { calls++; };
    await ui.save(); assert.equal(calls, 0); assert.equal(nodes['general-content-error'].hidden, false);
    input.value = 'neu@example.test'; input.events.input(); ui.dirty = true;
    let finish;
    api.request = (url, form) => {
        calls++; assert.match(url, /general\/content\?locale=de-DE$/);
        const input = JSON.parse(form.get('payload')); assert.equal(input.version, 0);
        assert.equal(input.elements.contact.id, 'contact1'); assert.equal(input.elements.contact.elements.email, 'neu@example.test');
        return new Promise(resolve => { finish = resolve; });
    };
    const saving = ui.save(); await ui.save();
    assert.equal(calls, 1); assert.equal(ui.allowLeave(), false); assert.equal(nodes['general-content-element-fields'].disabled, true);
    finish({ ...data(), values: { version: 1 }, elements: { contact: { id: 'contact1', elements: { email: 'neu@example.test' } } } }); await saving;
    assert.equal(ui.dirty, false); assert.equal(nodes['general-content-success'].hidden, false);
    ui.dirty = true;
    api.request = async () => { throw Object.assign(new Error('Konflikt'), { status: 409 }); }; await ui.save();
    assert.equal(ui.elements.state.contact.instances[0].fields.email.value, 'neu@example.test');
    assert.equal(nodes['general-content-reload'].hidden, false); assert.equal(ui.dirty, true);
});

test('general locale changes protect unsaved values and restore the old language during saves', async () => {
    const { ui, api } = setup(async () => data()); await ui.load(); ui.dirty = true;
    window.confirm = () => false; api.contentLocale = 'en-GB'; await ui.load();
    assert.equal(api.contentLocale, 'de-DE'); assert.equal(ui.dirty, true);
    window.confirm = () => true; let finish;
    api.request = () => new Promise(resolve => { finish = resolve; }); const saving = ui.save();
    api.contentLocale = 'en-GB'; await ui.load(); assert.equal(api.contentLocale, 'de-DE');
    finish({ ...data(), values: { version: 1 } }); await saving;
});

test('readonly controls cannot submit and stale responses cannot restore logged-out general content', async () => {
    const { ui, nodes, api } = setup(async () => ({ ...data(), canEdit: false })); await ui.load();
    assert.equal(nodes['general-content-element-fields'].disabled, true); assert.equal(nodes['general-content-element-save'].hidden, true);
    let called = false; api.request = async () => { called = true; }; await ui.save(); assert.equal(called, false);
    let finish; api.request = () => new Promise(resolve => { finish = resolve; }); const loading = ui.load(true);
    ui.reset(); finish(data()); await loading;
    assert.equal(nodes['general-content-form'].hidden, true); assert.equal(ui.data, null);
});

test('general template uses independent forms, linked errors and dashboard navigation guards', async () => {
    const html = await readFile(new URL('../templates/dashboard/general-content.php', import.meta.url), 'utf8');
    const page = await readFile(new URL('../public/assets/js/dashboard/page.js', import.meta.url), 'utf8');
    assert.match(html, /general-content-element-errors/); assert.match(html, /role="alert" tabindex="-1"/);
    assert.doesNotMatch(html, /style=/); assert.match(page, /customGeneral\.allowLeave\(\)/);
    assert.match(page, /customGeneral\.dirty \|\| customGeneral\.saving/);
});
