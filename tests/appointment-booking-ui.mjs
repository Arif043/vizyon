import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fixture } from './Feature/Content/ui-fixture.mjs';
import { PublicBooking } from '../public/assets/js/appointments/public.js';
import { BookingCancel } from '../public/assets/js/appointments/cancel.js';
import { today } from '../public/assets/js/appointments/view.js';

const service = { id: 4, name: 'Erstgespräch', description: '', duration: 30, location: 'Praxis' };
const slots = days => ({ service: 4, timezone: 'Europe/Berlin', from: '2026-12-07', to: '2026-12-13', days });
const monday = { date: '2026-12-07', slots: [{ start: '09:00', startsAt: '2026-12-07T08:00:00+00:00' }, { start: '09:30', startsAt: '2026-12-07T08:30:00+00:00' }] };

function setup(request, data = {}) {
    const state = fixture(async () => ({})); const original = state.root.querySelector;
    Object.assign(state.root.dataset, { basePath: '', locale: 'de-DE', ...data });
    state.root.querySelector = selector => original('#public-' + /"([^"]+)"/.exec(selector)[1]);
    const get = name => state.root.querySelector(`[data-appointment="${name}"]`);
    return { get, ui: new PublicBooking(state.root, { request }), cancel: token => new BookingCancel(state.root, token, { request }) };
}

test('one bookable type is chosen automatically and its free days are listed', async () => {
    const paths = [];
    const { ui, get } = setup(async path => { paths.push(path); return path.includes('/services') ? { services: [service], timezone: 'Europe/Berlin' } : slots([monday]); });
    await ui.load();
    assert.equal(paths[0], '/api/v1/appointments/services?locale=de-DE');
    const from = today('Europe/Berlin'); assert.match(paths[1], new RegExp(`/slots\\?service=4&from=${from}&to=\\d{4}-\\d\\d-\\d\\d$`));
    assert.equal(get('form').hidden, false); assert.equal(get('times').hidden, false); assert.equal(get('previous').disabled, true);
    assert.equal(get('days').children.length, 1); assert.equal(get('days').children[0].children[1].children.length, 2);
    assert.equal(get('empty').hidden, true); assert.equal(get('loading').hidden, true);
});

test('without bookable types the widget says so instead of showing a form', async () => {
    const { ui, get } = setup(async () => ({ services: [], timezone: 'UTC' }));
    await ui.load(); assert.equal(get('unavailable').hidden, false); assert.equal(get('form').hidden, true);
});

test('booking checks the form, sends one request identity and confirms by e-mail', async () => {
    let sent; const { ui, get } = setup(async (path, payload) => {
        if (payload) { sent = payload; return { booking: { service: 'Erstgespräch', start: '2026-12-07T09:30', end: '2026-12-07T10:00', status: 'confirmed' } }; }
        return path.includes('/services') ? { services: [service, { ...service, id: 5, name: 'Beratung' }], timezone: 'Europe/Berlin' } : slots([monday]);
    });
    await ui.load(); assert.equal(get('times').hidden, true);
    await ui.choose(4); await ui.submit();
    assert.equal(sent, undefined); assert.equal(get('start-error').hidden, false); assert.equal(get('name').attributes['aria-invalid'], 'true');
    assert.equal(get('errors').children[0].children[0].href, '#public-appointment-times', 'The summary names the missing time first.');
    assert.equal(get('retry').hidden, true, 'Retrying cannot fix own input.');
    ui.pick('2026-12-07T09:30');
    assert.equal(get('start-error').hidden, true); assert.equal(get('name').attributes['aria-invalid'], 'true', 'Picking a time keeps the other errors.');
    get('name').value = ' Vera Gast '; get('email').value = 'vera@example.org'; get('privacy').checked = true;
    const identity = ui.requestId; await ui.submit();
    assert.deepEqual(sent, { service: 4, start: '2026-12-07T09:30', name: 'Vera Gast', email: 'vera@example.org', phone: '', message: '', privacy: true, website: '', locale: 'de-DE', requestId: identity });
    assert.equal(get('success').hidden, false); assert.match(get('success-text').textContent, /09:30 Uhr ist gebucht\. Die Bestätigung geht an vera@example\.org/);
    assert.notEqual(ui.requestId, identity); assert.equal(get('form').hidden, true);
});

test('a slot taken meanwhile reloads the free times and keeps the contact data', async () => {
    let calls = 0; const { ui, get } = setup(async (path, payload) => {
        if (payload) throw Object.assign(new Error('Dieses Zeitfenster ist leider nicht mehr frei.'), { status: 409 });
        if (path.includes('/slots')) calls++;
        return path.includes('/services') ? { services: [service], timezone: 'Europe/Berlin' } : slots([monday]);
    });
    await ui.load(); ui.pick('2026-12-07T09:00'); get('name').value = 'Vera'; get('email').value = 'vera@example.org'; get('privacy').checked = true;
    await ui.submit();
    assert.equal(calls, 2); assert.equal(ui.start, null); assert.equal(get('error').hidden, false); assert.equal(get('retry').hidden, true);
    assert.equal(get('name').value, 'Vera'); assert.equal(get('summary').textContent, '');
});

test('the cancel page shows the booking and cancels only on the button', async () => {
    const token = 'A'.repeat(43); const requests = [];
    const view = (status, cancellable) => ({ booking: { service: 'Erstgespräch', location: '', status, start: '2026-12-07T09:00', end: '2026-12-07T09:30' }, cancellable, deadline: '2026-12-06T09:00', contact: null });
    const { cancel, get } = setup(async (path, payload) => { requests.push([path, payload]); return payload ? view('cancelled_by_customer', false) : view('confirmed', true); });
    const page = cancel(token); await page.load();
    assert.deepEqual(requests, [[`/api/v1/appointments/bookings/cancel/${token}`, undefined]]);
    assert.equal(get('cancel').hidden, false); assert.match(get('state').textContent, /bis .* 09:00 Uhr online absagen/);
    await page.cancel(); assert.deepEqual(requests[1][1], {}); assert.equal(get('cancel').hidden, true); assert.match(get('state').textContent, /ist abgesagt/);
    const broken = cancel('kurz'); await broken.load(); assert.equal(get('error').hidden, false);
});
