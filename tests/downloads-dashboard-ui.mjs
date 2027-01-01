import { test } from 'node:test';
import assert from 'node:assert/strict';
import { element, find, free, gated, root } from './Feature/Download/dom.mjs';

const { Downloads, downloadRoute } = await import('../public/assets/js/dashboard/downloads.js');

/** The dashboard API of one funnel: the offers, and the funnel overview its settings belong to. */
const funnelApi = data => ({ basePath: '/cms', request: async path => {
    if (path.includes('/contacts')) return { total: 0 };
    if (!path.includes('/funnels')) return data;
    return { funnels: data.offers.map(item => ({ id: item.id, name: item.title, published: item.published, nodes: [], edges: [] })), newsletter: {} };
} });

test('dashboard routes and the mail warning', async () => {
    assert.deepEqual(downloadRoute('#downloads'), { view: 'list' }); assert.deepEqual(downloadRoute('#downloads/files'), { view: 'list' });
    assert.deepEqual(downloadRoute('#downloads/new'), { view: 'new' });
    assert.deepEqual(downloadRoute('#downloads/new/file'), { view: 'form', mode: 'new', kind: 'file' });
    assert.deepEqual(downloadRoute(`#downloads/free/${free.id}`), { view: 'form', mode: 'free', id: free.id });
    assert.deepEqual(downloadRoute(`#downloads/${gated.id}`), { view: 'funnel', id: gated.id, section: '', step: '' });
    assert.deepEqual(downloadRoute(`#downloads/${gated.id}/followup`), { view: 'funnel', id: gated.id, section: '', step: 'followup' });
    assert.deepEqual(downloadRoute(`#downloads/${gated.id}/settings`), { view: 'funnel', id: gated.id, section: 'offer', step: '' });
    assert.deepEqual(downloadRoute(`#downloads/${gated.id}/settings/shipping`), { view: 'funnel', id: gated.id, section: 'shipping', step: '' });
    assert.deepEqual(downloadRoute(`#downloads/${gated.id}/contacts`), { view: 'contacts', id: gated.id });
    assert.deepEqual(downloadRoute('#downloads/contacts'), { view: 'contacts', id: '' });
    const area = root('x'); const offer = { ...gated, requiresEmail: false, published: true, locale: 'de-DE', downloads: 3, version: 2 };
    const data = { offers: [offer], locales: ['de-DE'], defaultLocale: 'de-DE', mail: { configured: false, origin: true }, extensions: ['pdf'], maxBytes: 52428800 };
    const ui = new Downloads(area.node, { request: async () => data });
    await ui.load(`#downloads/free/${gated.id}`);
    assert.equal(area.nodes['download-editor'].hidden, false); assert.equal(area.nodes['download-list'].hidden, true);
    assert.equal(area.nodes['download-heading'].value, 'Checkliste'); assert.equal(area.nodes['download-access-free'].checked, true);
    assert.match(area.nodes['download-mail-warning'].textContent, /SMTP/); assert.equal(area.nodes['download-mail-warning'].hidden, false);
    assert.equal(area.nodes['download-loading'].hidden, true); assert.equal(area.nodes['download-delete'].hidden, false);
});

test('a new offer without a file is stopped before any request', async () => {
    const area = root('x'); const calls = [];
    const data = { offers: [], locales: ['de-DE'], defaultLocale: 'de-DE', mail: { configured: true, origin: true }, extensions: ['pdf'], maxBytes: 1024 };
    const ui = new Downloads(area.node, { request: async (path, payload) => { calls.push(payload); return data; } });
    await ui.load('#downloads/new/file'); assert.equal(area.nodes['download-save'].textContent, 'Funnel anlegen');
    area.nodes['download-file'].files = []; ui.offers.save();
    assert.equal(calls.length, 1); assert.equal(area.nodes['download-file-error'].hidden, false);
    area.nodes['download-file'].files = [{ name: 'liste.pdf', size: 2048 }]; ui.offers.selected();
    assert.equal(area.nodes['download-current'].hidden, true, 'A chosen file replaces the no-file hint.'); assert.match(area.nodes['download-file-selected'].textContent, /liste\.pdf/);
});

test('the contact list shows the Reach transfer only when Reach is connected', async () => {
    const { ContactList } = await import('../public/assets/js/dashboard/download-contacts.js');
    const nodes = {}; const get = key => nodes[key] ??= element();
    const list = new ContactList({ get, api: { basePath: '' } });
    const contact = { id: 1, email: 'a@example.org', offerTitle: 'Ratgeber', offerId: 'x', confirmed: true, newsletter: true, newsletterRequested: true,
        requestedAt: '2026-12-01T10:00:00+00:00', reach: 'pending' };
    const newsletter = reach => { list.render({ contacts: [contact], total: 1, offset: 0, limit: 50, reach }); return get('contact-rows').children[0].children[3].textContent; };
    assert.equal(newsletter(false), 'Ja');
    assert.equal(newsletter(true), 'Ja, wird an Reach übertragen');
    contact.reach = 'synced'; assert.equal(newsletter(true), 'Ja, in Reach');
});

test('the dashboard edits the newsletter exchange as a third access mode', async () => {
    const area = root('x'); const offer = { ...gated, newsletterExchange: true, published: true, locale: 'de-DE', downloads: 0, version: 1 };
    const data = { offers: [offer], locales: ['de-DE'], defaultLocale: 'de-DE', mail: { configured: true, origin: true }, extensions: ['pdf'], maxBytes: 1024 };
    const ui = new Downloads(area.node, funnelApi(data));
    await ui.load(`#downloads/${gated.id}/settings`);
    assert.equal(area.nodes['download-access-newsletter'].checked, true);
    assert.match(area.nodes['download-newsletterText-label'].textContent, /Pflichtfeld/);
    const payload = ui.offers.payload(); assert.equal(payload.requiresEmail, true); assert.equal(payload.newsletterExchange, true);
});

test( 'the funnel settings never touch tags, follow-ups or the next step', async () => {
    const area = root('x'); const offer = { ...gated, reachTags: ['Thema KI'], published: true, locale: 'de-DE', downloads: 0, version: 1 };
    const data = { offers: [offer], locales: ['de-DE'], defaultLocale: 'de-DE', mail: { configured: true, origin: true }, extensions: ['pdf'], maxBytes: 1024 };
    const ui = new Downloads(area.node, funnelApi(data));
    await ui.load(`#downloads/${gated.id}/settings`);
    const payload = ui.offers.payload();
    for (const key of ['reachTags', 'nextStep', 'series', 'welcome']) assert.equal(key in payload, false, key);
});

test('the dashboard shows, replaces and removes the preview image of an offer', async () => {
    const area = root('x'); const offer = { ...gated, preview: { path: '/media/' + 'd'.repeat(32) + '/file', width: 400, height: 300, alt: 'Cover' }, previewAlt: 'Cover', published: true, locale: 'de-DE', downloads: 0, version: 1 };
    const data = { offers: [offer], locales: ['de-DE'], defaultLocale: 'de-DE', mail: { configured: true, origin: true }, extensions: ['pdf'], maxBytes: 1024 };
    const ui = new Downloads(area.node, funnelApi(data));
    await ui.load(`#downloads/${gated.id}/settings`);
    assert.equal(area.nodes['download-preview-image'].hidden, false); assert.equal(area.nodes['download-preview-image'].src, `/cms/media/${'d'.repeat(32)}/file`);
    assert.equal(area.nodes['download-previewAlt'].value, 'Cover'); assert.equal(area.nodes['download-preview-remove'].hidden, false);
    area.nodes['download-preview-remove'].events.click();
    assert.equal(area.nodes['download-preview-image'].hidden, true); assert.match(area.nodes['download-preview-current'].textContent, /beim Speichern entfernt/);
    const payload = ui.offers.payload(); assert.equal(payload.removePreview, true); assert.equal(payload.previewAlt, 'Cover');
});

test('switching to the newsletter exchange swaps only the untouched default privacy text', async () => {
    const area = root('x'); const data = { offers: [], locales: ['de-DE'], defaultLocale: 'de-DE', mail: { configured: true, origin: true }, extensions: ['pdf'], maxBytes: 1024 };
    const ui = new Downloads(area.node, { request: async () => data }); await ui.load('#downloads/new/file');
    const consent = area.nodes['download-consentText']; assert.match(consent.value, /nur, um dir den Download-Link/);
    area.nodes['download-access-email'].checked = false; area.nodes['download-access-newsletter'].checked = true; ui.offers.access();
    assert.match(consent.value, /Download-Link und unseren Newsletter/); assert.doesNotMatch(consent.value, /nur, um/);
    area.nodes['download-access-newsletter'].checked = false; area.nodes['download-access-email'].checked = true; ui.offers.access();
    assert.match(consent.value, /nur, um dir den Download-Link/);
    consent.value = 'Eigener Text.'; area.nodes['download-access-email'].checked = false; area.nodes['download-access-newsletter'].checked = true; ui.offers.access();
    assert.equal(consent.value, 'Eigener Text.');
});

test('the dashboard edits the own page of an offer, keeps its texts when switched off and opens it on errors', async () => {
    const area = root('x'); const page = { enabled: true, path: '/checkliste', title: '', description: '', eyebrow: 'Kostenlos', heading: 'Eins\nZwei', intro: '', contents: ['A', 'B'], facts: '' };
    const offer = { ...gated, page, published: false, locale: 'de-DE', downloads: 0, version: 1 };
    const data = { offers: [offer], locales: ['de-DE'], defaultLocale: 'de-DE', mail: { configured: true, origin: true }, extensions: ['pdf'], maxBytes: 1024, pages: { available: false } };
    const ui = new Downloads(area.node, funnelApi(data));
    await ui.load(`#downloads/${gated.id}/settings`);
    assert.equal(area.nodes['download-page-enabled'].checked, true); assert.equal(area.nodes['download-page-fields'].hidden, false);
    assert.equal(area.nodes['download-page-contents'].value, 'A\nB'); assert.equal(area.nodes['download-page-unavailable'].hidden, false);
    assert.match(area.nodes['download-embed'].textContent, /Eigene Seite: \/checkliste \(erscheint nach dem Veröffentlichen\)/);
    area.nodes['download-page-enabled'].checked = false; area.nodes['download-page-enabled'].events.change();
    assert.equal(area.nodes['download-page-fields'].hidden, true);
    assert.deepEqual(ui.offers.payload().page, { enabled: false, path: '/checkliste', eyebrow: 'Kostenlos', heading: 'Eins\nZwei', intro: '', contents: 'A\nB', facts: '', title: '', description: '' });
    ui.offers.errors({ 'page.path': 'Schon vergeben.' });
    assert.equal(area.nodes['download-page-path-error'].textContent, 'Schon vergeben.'); assert.equal(area.nodes['download-page-fields'].hidden, false);
    data.pages.available = true; ui.offers.fill(data, { ...offer, page: undefined });
    assert.equal(area.nodes['download-page-unavailable'].hidden, true); assert.equal(area.nodes['download-page-enabled'].checked, false);
});

test('a download field of posts offers the downloads by title and keeps an unknown saved ID', async () => {
    const { fillChoices, choiceLabel } = await import('../public/assets/js/dashboard/download-choices.js');
    const select = element('select'); const offers = [{ id: 'a'.repeat(32), title: 'Checkliste', locale: 'de-DE', published: true }, { id: 'b'.repeat(32), title: 'Vorlage', locale: 'en-GB', published: false }];
    fillChoices(select, offers, 'c'.repeat(32));
    assert.deepEqual(select.children.map(option => option.value), ['', 'a'.repeat(32), 'b'.repeat(32), 'c'.repeat(32)]);
    assert.equal(select.children[0].textContent, 'Kein Download'); assert.equal(select.value, 'c'.repeat(32));
    assert.equal(choiceLabel(offers[0]), 'Checkliste · Deutsch (Deutschland)'); assert.match(choiceLabel(offers[1]), /Englisch \(Vereinigtes Königreich\) · Entwurf/);
});
