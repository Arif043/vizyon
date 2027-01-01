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
globalThis.history = { pushState(a, b, hash) { location.hash = hash; }, replaceState(a, b, hash) { location.hash = hash; } };
globalThis.location = { hash: '' };

const { PublicDownloads } = await import('../public/assets/js/downloads/public.js');
const { DownloadConfirm } = await import('../public/assets/js/downloads/confirm.js');
const { Downloads, downloadRoute } = await import('../public/assets/js/dashboard/downloads.js');

function root(prefix, data = {}) {
    const nodes = {}; const node = element('section'); Object.assign(node.dataset, data);
    node.querySelector = selector => { const key = /"([^"]+)"|#(.+)$/.exec(selector); const name = key ? key[1] ?? key[2] : selector; const found = nodes[name] ??= element();
        found.querySelector ??= node.querySelector; found.querySelectorAll ??= () => []; return found; };
    return { node, nodes, get: name => node.querySelector(`[data-${prefix}="${name}"]`) };
}
const find = (tree, test) => { if (test(tree)) return tree; for (const child of tree.children || []) { const hit = find(child, test); if (hit) return hit; } return null; };
const gated = { id: 'a'.repeat(32), title: 'Checkliste', description: 'Eine Seite.', requiresEmail: true, consentText: 'Hinweis', newsletterText: 'Newsletter?', file: { name: 'liste.pdf', size: 1258291 } };
const free = { ...gated, id: 'b'.repeat(32), title: 'Preise', requiresEmail: false, newsletterText: '', file: { name: 'preise.txt', size: 12 } };

test('the website lists offers of its language: free files link directly, others get the request form', async () => {
    const paths = []; const widget = root('download', { locale: 'en-GB' });
    const ui = new PublicDownloads(widget.node, { basePath: '/cms', request: async path => { paths.push(path); return { offers: [gated, free] }; } });
    await ui.load();
    assert.deepEqual(paths, ['/api/v1/downloads?locale=en-GB']);
    assert.equal(widget.get('list').hidden, false); assert.equal(widget.get('empty').hidden, true); assert.equal(widget.get('loading').hidden, true);
    const [first, second] = widget.get('list').children;
    assert.ok(find(first, item => item.tagName === 'FORM'));
    const link = find(second, item => item.tagName === 'A'); assert.equal(link.href, `/cms/api/v1/downloads/${free.id}/file`);
    assert.match(find(first, item => item.className === 'download-offer-hint').textContent, /^PDF · 1\.2 MB$/);
});

test('loading errors offer a retry and an empty list says so', async () => {
    let fail = true; const widget = root('download');
    const ui = new PublicDownloads(widget.node, { basePath: '', request: async () => { if (fail) throw new Error('Netz weg'); return { offers: [] }; } });
    await ui.load(); assert.equal(widget.get('error').hidden, false); assert.equal(widget.get('error-message').textContent, 'Netz weg');
    fail = false; await widget.get('retry').events.click();
    assert.equal(widget.get('error').hidden, true); assert.equal(widget.get('empty').hidden, false);
});

test('the request form checks consent, reuses its request identity after a failure and then confirms', async () => {
    const sent = []; let fail = true; const widget = root('download');
    const api = { basePath: '', request: async (path, payload) => {
        if (!payload) return { offers: [gated] };
        sent.push([path, payload]); if (fail) { fail = false; throw Object.assign(new Error('Serverfehler'), { status: 500 }); } return { sent: true };
    } };
    await new PublicDownloads(widget.node, api).load();
    const item = widget.get('list').children[0]; const form = find(item, node => node.tagName === 'FORM');
    const email = find(form, node => node.id === `download-${gated.id}-email`); const consent = find(form, node => node.id === `download-${gated.id}-consent`);
    email.value = 'anna@example.org'; await form.events.submit({ preventDefault() {} });
    assert.equal(sent.length, 0, 'Without consent nothing is sent.'); assert.equal(consent.attributes['aria-invalid'], 'true');
    consent.checked = true; await form.events.submit({ preventDefault() {} });
    const problem = find(item, node => node.attributes.role === 'alert'); assert.equal(problem.hidden, false);
    await find(problem, node => node.tagName === 'BUTTON').events.click();
    assert.equal(sent.length, 2); assert.equal(sent[0][0], `/api/v1/downloads/${gated.id}/requests`);
    assert.match(sent[0][1].requestId, /^[a-f0-9]{32}$/); assert.equal(sent[1][1].requestId, sent[0][1].requestId);
    assert.deepEqual({ ...sent[1][1], requestId: '' }, { email: 'anna@example.org', consent: true, newsletter: false, requestId: '', website: '', origin: { source: '', campaign: '', entryPath: '', variant: '' } });
    assert.equal(form.hidden, true); assert.match(find(item, node => node.className === 'download-offer-success').children[1].textContent, /anna@example\.org/);
});

test('the link page shows the offer and downloads only on an explicit click', async () => {
    const token = 'T'.repeat(43); const page = root('download'); const requests = []; const saved = [];
    globalThis.fetch = async (url, options) => { requests.push([url, options.method]); return { ok: true, blob: async () => 'bytes' }; };
    const ui = new DownloadConfirm(page.node, token, { basePath: '/cms', request: async path => { requests.push([path, 'GET']); return { title: 'Checkliste', file: gated.file }; } }, (blob, name) => saved.push([blob, name]));
    await ui.load();
    assert.equal(page.get('title').textContent, 'Checkliste'); assert.deepEqual(requests, [[`/api/v1/downloads/links/${token}`, 'GET']]);
    await page.get('download').events.click();
    assert.deepEqual(requests[1], [`/cms/api/v1/downloads/links/${token}`, 'POST']); assert.deepEqual(saved, [['bytes', 'liste.pdf']]);
    assert.equal(page.get('done').hidden, false);
});

test('a broken or expired link explains itself without a pointless retry', async () => {
    const page = root('download');
    await new DownloadConfirm(page.node, 'kurz', { request: async () => ({}) }).load();
    assert.equal(page.get('error').hidden, false); assert.equal(page.get('retry').hidden, true);
});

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

test('a newsletter exchange asks for the sign-up as its one required checkbox', async () => {
    const sent = []; const widget = root('download'); const exchange = { ...gated, newsletterExchange: true, newsletterText: 'Ja, Newsletter und Ratgeber als Dankeschön.' };
    const api = { basePath: '', request: async (path, payload) => { if (!payload) return { offers: [exchange] }; sent.push(payload); return { sent: true }; } };
    await new PublicDownloads(widget.node, api).load();
    const item = widget.get('list').children[0]; const form = find(item, node => node.tagName === 'FORM');
    assert.equal(find(form, node => node.id === `download-${gated.id}-consent`), null, 'The privacy notice is text, not a checkbox.');
    assert.ok(find(form, node => node.textContent === 'Hinweis'));
    assert.equal(find(form, node => node.tagName === 'BUTTON').textContent, 'Anmelden und Link anfordern');
    const newsletter = find(form, node => node.id === `download-${gated.id}-newsletter`); assert.equal(newsletter.required, true);
    find(form, node => node.id === `download-${gated.id}-email`).value = 'anna@example.org';
    await form.events.submit({ preventDefault() {} }); assert.equal(sent.length, 0); assert.equal(newsletter.attributes['aria-invalid'], 'true');
    newsletter.checked = true; await form.events.submit({ preventDefault() {} });
    assert.equal(sent.length, 1); assert.equal(sent[0].newsletter, true);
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

test('the website shows a preview image above the offer, decorative without alt text', async () => {
    const widget = root('download', { locale: 'de-DE' }); const withPreview = { ...gated, preview: { path: '/media/' + 'c'.repeat(32) + '/file', width: 600, height: 800, alt: 'Erste Seite' } };
    const ui = new PublicDownloads(widget.node, { basePath: '/cms', request: async () => ({ offers: [withPreview, { ...free, preview: null }] }) });
    await ui.load();
    const [first, second] = widget.get('list').children;
    const image = first.children[0];
    assert.equal(image.tagName, 'IMG'); assert.equal(image.src, `/cms/media/${'c'.repeat(32)}/file`); assert.equal(image.alt, 'Erste Seite');
    assert.equal(image.width, 600); assert.equal(image.height, 800); assert.equal(image.loading, 'lazy');
    assert.equal(first.children[1].tagName, 'H3'); assert.equal(second.children[0].tagName, 'H3');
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
    assert.deepEqual(ui.offers.payload().page, { enabled: false, path: '/checkliste', eyebrow: 'Kostenlos', heading: 'Eins\nZwei', intro: '', headingB: '', introB: '', contents: 'A\nB', facts: '', title: '', description: '' });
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
