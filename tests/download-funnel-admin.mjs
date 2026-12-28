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
    node.querySelector = selector => { const name = /#(.+)$/.exec(selector)[1]; return nodes[name] ??= element(); };
    return { node, nodes, get: key => node.querySelector(`#download-${key}`) };
}
const text = tree => [tree.textContent, ...(tree.children || []).map(text)].join(' ');
const step = { enabled: true, heading: 'Sollen wir sprechen?', text: '', label: 'Erstgespräch buchen', url: '/termin' };
const mails = [{ day: 0, subject: 'Willkommen', body: 'Hallo' }, { day: 2, subject: 'Der Fehler', body: 'Text' }];
const offer = { id: 'a'.repeat(32), title: 'Checkliste', description: '', requiresEmail: true, consentText: 'Hinweis', newsletterText: 'Ja', file: { name: 'liste.pdf', size: 2048 },
    published: true, locale: 'de-DE', downloads: 0, version: 3, nextStep: step, series: { enabled: true, stopOnBooking: true, mails } };
const base = { offers: [offer], locales: ['de-DE'], defaultLocale: 'de-DE', mail: { configured: true, origin: true }, extensions: ['pdf'], maxBytes: 1024, pages: { available: true } };
const totals = { views: 200, requests: 20, confirmations: 15, nextSteps: 3, bookings: 1, mails: 12, unsubscribes: 1 };
const report = { days: 30, benchmarks: { optin: 20, confirmation: 60, nextStep: 10 }, sample: 30, testViews: 100, offers: [
    { id: offer.id, title: 'Checkliste', published: true, requiresEmail: true, hasNextStep: true, hasSeries: true, seriesMails: 2, totals,
        rates: { optin: 10, confirmation: 75, nextStep: 20, booking: 6.7 }, bottleneck: 'optin',
        test: { since: '2026-12-01', a: { views: 100, requests: 8, rate: 8 }, b: { views: 100, requests: 12, rate: 12 }, leader: 'b', enough: true, significant: false },
        sources: [{ name: 'linkedin', contacts: 12, confirmed: 9, booked: 1 }, { name: '', contacts: 8, confirmed: 6, booked: 0 }], entries: [] },
    { id: 'b'.repeat(32), title: 'Preise', published: true, requiresEmail: false, hasNextStep: false, hasSeries: false, seriesMails: 0,
        totals: { ...totals, views: 0, requests: 0 }, rates: {}, bottleneck: null, test: null, sources: [], entries: [] }] };

test('the form shows, sends and folds next step and follow-up e-mails', async () => {
    const page = area(); const ui = new Downloads(page.node, { request: async () => base });
    await ui.load(`#downloads/${offer.id}`);
    assert.equal(page.get('next-enabled').checked, true); assert.equal(page.get('next-fields').hidden, false); assert.equal(page.get('next-url').value, '/termin');
    assert.equal(page.get('series-mails').children.length, 2); assert.equal(page.get('series-mails').children[1].children[0].textContent, 'Tag 2 · Der Fehler');
    assert.equal(page.get('series-template').hidden, true, 'The skeleton is offered only for an empty series.');
    const payload = ui.offers.payload(); assert.deepEqual(payload.nextStep, step); assert.deepEqual(payload.series, { enabled: true, stopOnBooking: true, mails });
    page.get('series-add').events.click();
    assert.equal(ui.offers.payload().series.mails[2].day, 4, 'A new e-mail proposes a later day.'); assert.equal(ui.offers.dirty, true);
    assert.equal(page.get('series-mails').children[2].open, true);
    ui.offers.funnel.mails[2].day.value = ''; assert.equal(ui.offers.payload().series.mails[2].day, null, 'An emptied day is no day 0.');
    ui.offers.funnel.mails[0].root.children.at(-1).events.click();
    assert.deepEqual(ui.offers.payload().series.mails.map(mail => mail.subject), ['Der Fehler', '']);
});

test('errors of next step and series open their part and mark the e-mail', async () => {
    const page = area(); const ui = new Downloads(page.node, { request: async () => ({ ...base, offers: [{ ...offer, nextStep: { ...step, enabled: false }, series: { enabled: false, stopOnBooking: false, mails } }] }) });
    await ui.load(`#downloads/${offer.id}`);
    assert.equal(page.get('next-fields').hidden, true); assert.equal(page.get('series-fields').hidden, true); assert.equal(page.get('series-stopOnBooking').checked, false);
    ui.offers.errors({ 'nextStep.url': 'Bitte einen Pfad angeben.', 'series.mails.1.day': 'Später als die E-Mail davor.', 'series.enabled': 'Braucht eine Einwilligung.' });
    assert.equal(page.get('next-url-error').textContent, 'Bitte einen Pfad angeben.'); assert.equal(page.get('next-fields').hidden, false);
    assert.equal(page.get('series-enabled-error').hidden, false); assert.equal(page.get('series-fields').hidden, false);
    const second = ui.offers.funnel.mails[1]; assert.equal(second.root.open, true); assert.equal(second.errors.day.textContent, 'Später als die E-Mail davor.'); assert.equal(second.day.attributes['aria-invalid'], 'true');
    ui.offers.errors(); assert.equal(second.errors.day.hidden, true); assert.equal(second.day.attributes['aria-invalid'], undefined);
});

test('an empty series offers a skeleton of five e-mails', async () => {
    const page = area(); const ui = new Downloads(page.node, { request: async () => ({ ...base, offers: [] }) });
    await ui.load('#downloads/new'); assert.equal(page.get('series-template').hidden, false);
    page.get('series-template').events.click();
    assert.deepEqual(ui.offers.payload().series.mails.map(mail => mail.day), [0, 1, 3, 5, 7]); assert.equal(page.get('series-template').hidden, true);
    assert.ok(ui.offers.payload().series.mails.every(mail => mail.subject && mail.body));
});

test('the funnel tab shows steps, the weakest step, the split test and origins for offers with a form', async () => {
    assert.deepEqual(downloadRoute('#downloads/funnel'), { tab: 'funnel', id: '' });
    const page = area(); const paths = []; page.get('funnel-period').value = '90';
    const ui = new Downloads(page.node, { request: async path => { paths.push(path); return path.includes('/funnel') ? report : base; } });
    await ui.load('#downloads/funnel');
    assert.equal(paths[1], '/api/v1/admin/downloads/funnel?days=90'); assert.equal(page.get('funnel').hidden, false); assert.equal(page.get('offers').hidden, true);
    assert.equal(page.get('funnel-list').children.length, 1, 'Free files have no funnel.'); assert.equal(page.get('funnel-empty').hidden, true);
    const card = text(page.get('funnel-list').children[0]);
    assert.match(card, /Eingetragen\s+20\s+10 % der Besucher · Richtwert ab 20 %/); assert.match(card, /Engpass: die Eintragung/);
    assert.match(card, /Follow-up-E-Mails: 12 gesendet, 1 Abmeldung\./); assert.match(card, /B, zweite Überschrift: 12 von 100 Besuchern eingetragen \(12 %\)/);
    assert.match(card, /Der Unterschied kann Zufall sein/); assert.match(card, /linkedin\s+12\s+9\s+1/); assert.match(card, /Direkt oder unbekannt/);
    assert.equal(page.get('tab-funnel').attributes['aria-current'], 'page');
});

test('the funnel tab says when visitors are too few, when nothing is measured and offers a retry on errors', async () => {
    const page = area(); let mode = 'few';
    const few = { ...report, offers: [{ ...report.offers[0], bottleneck: null, test: null, totals: { ...totals, views: 12 } }] };
    const ui = new Downloads(page.node, { request: async path => { if (!path.includes('/funnel')) return base; if (mode === 'fail') throw Object.assign(new Error('Serverfehler'), { status: 500 }); return mode === 'few' ? few : { ...report, offers: [] }; } });
    await ui.load('#downloads/funnel'); assert.match(text(page.get('funnel-list').children[0]), /Noch zu wenige Besucher für eine Aussage: 12 von mindestens 30/);
    few.offers[0].totals = { ...totals, views: 40, requests: 10, confirmations: 0 }; await ui.funnel.load();
    assert.match(text(page.get('funnel-list').children[0]), /Noch zu wenige Eintragungen für eine Aussage: 10 von mindestens 30/, 'A step with too few people is not called fine.');
    mode = 'none'; await page.get('funnel-period').events.change(); assert.equal(page.get('funnel-empty').hidden, false); assert.equal(page.get('funnel-list').hidden, true);
    mode = 'fail'; await ui.funnel.load(); assert.equal(page.get('error').hidden, false); assert.equal(page.get('retry').hidden, false);
    mode = 'none'; await page.get('retry').events.click(); assert.equal(page.get('error').hidden, true);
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
