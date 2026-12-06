import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fixture } from './Feature/Content/ui-fixture.mjs';
import { Appointments, appointmentRoute } from '../public/assets/js/dashboard/appointments.js';

const type = { id: 4, version: 2, texts: { 'de-DE': { name: 'Erstgespräch', description: '' } }, duration: 45, slotInterval: 15, bufferBefore: 0,
    bufferAfter: 10, leadMinutes: 240, windowDays: 60, position: 0, location: 'Praxis', active: true, staffIds: [7] };
const member = { id: 7, version: 3, name: 'Anna Berg', email: 'anna@example.org', active: true, user: null, dailyLimit: null, typeIds: [4], absences: [] };
const state = (extra = {}) => ({ timezone: 'Europe/Berlin', locales: ['de-DE', 'en-GB'], defaultLocale: 'de-DE', linkUsers: true,
    hours: { revision: 'r1', intervals: [{ weekday: 1, start: '09:00', end: '12:00' }, { weekday: 6, start: '10:00', end: '24:00' }] },
    exceptions: [], types: [type], staff: [member], users: [{ id: 1, label: 'Admin' }], ...extra });

function setup(request) {
    const { root, api } = fixture(request);
    const ui = new Appointments(root, api);
    return { ui, api, get: key => root.querySelector(`#appointment-${key}`) };
}

test('routes map tabs and ids, unknown routes fall back to bookings', () => {
    assert.deepEqual(appointmentRoute('#appointments'), { tab: 'bookings', id: '' });
    assert.deepEqual(appointmentRoute('#appointments/hours'), { tab: 'hours', id: '' });
    assert.deepEqual(appointmentRoute('#appointments/bookings/31'), { tab: 'bookings', id: 31 });
    assert.deepEqual(appointmentRoute('#appointments/types/new'), { tab: 'types', id: 'new' });
    assert.deepEqual(appointmentRoute('#appointments/staff/12'), { tab: 'staff', id: 12 });
    assert.deepEqual(appointmentRoute('#appointments/staff/0'), { tab: 'bookings', id: '' });
});

test('loading, failure with retry and the loaded opening hours are visible', async () => {
    let complete; const { ui, api, get } = setup(() => new Promise(resolve => { complete = resolve; }));
    const loading = ui.load('#appointments/hours'); assert.equal(get('loading').hidden, false); assert.equal(get('hours').hidden, true);
    complete(state()); await loading;
    assert.equal(get('loading').hidden, true); assert.equal(get('hours').hidden, false); assert.equal(get('types').hidden, true);
    assert.equal(get('tab-hours').attributes['aria-current'], 'page');
    assert.deepEqual(ui.editors.hours.payload().intervals, [{ weekday: 1, start: '09:00', end: '12:00' }, { weekday: 6, start: '10:00', end: '24:00' }]);
    api.request = async () => { throw new Error('Offline'); };
    await ui.load('#appointments/hours'); assert.equal(get('error').hidden, false); assert.equal(get('retry').hidden, false);
    api.request = async () => state(); await ui.retry(); assert.equal(get('error').hidden, true);
});

test('saving hours sends the revision once and keeps edits on a conflict', async () => {
    const { ui, api, get } = setup(async () => state()); await ui.load('#appointments/hours');
    ui.editors.hours.changed(); let calls = 0, complete;
    api.request = async (path, payload) => { calls++; assert.equal(path, '/api/v1/admin/appointments/hours'); assert.equal(payload.revision, 'r1'); return new Promise(resolve => { complete = resolve; }); };
    const saving = ui.editors.hours.save(); await ui.editors.hours.save(); assert.equal(calls, 1); assert.equal(await ui.allowLeave(), false);
    complete(state({ hours: { revision: 'r2', intervals: [] } })); await saving;
    assert.equal(ui.dirty, false); assert.equal(get('success').hidden, false); assert.equal(ui.editors.hours.revision, 'r2');
    ui.editors.hours.changed(); api.request = async () => { throw Object.assign(new Error('Geändert'), { status: 409 }); };
    await ui.editors.hours.save(); assert.equal(ui.dirty, true); assert.equal(get('reload').hidden, false); assert.equal(get('retry').hidden, true);
});

test('a new type opens under its new id; field errors stay at the field and in the list', async () => {
    const { ui, api, get } = setup(async () => state()); await ui.load('#appointments/types/new');
    assert.equal(get('type-form').hidden, false); assert.equal(get('type-title').textContent, 'Neue Terminart');
    ui.editors.types.texts['de-DE'].name.value = '<b>Beratung</b>'; get('type-duration').value = '3';
    api.request = async () => { throw Object.assign(new Error('Bitte die markierten Felder prüfen.'), { status: 422, fields: { duration: 'Bitte 5 bis 480.' } }); };
    await ui.editors.types.save();
    assert.equal(get('type-duration-error').textContent, 'Bitte 5 bis 480.'); assert.equal(get('type-duration').attributes['aria-invalid'], 'true');
    assert.equal(get('error-fields').children[0].textContent, 'Dauer: Bitte 5 bis 480.'); assert.equal(ui.editors.types.texts['de-DE'].name.value, '<b>Beratung</b>');
    api.request = async (path, payload) => {
        assert.equal(path, '/api/v1/admin/appointments/types'); assert.equal(payload.version, 0); assert.equal(payload.duration, 30);
        return state({ types: [type, { ...type, id: 9, texts: { 'de-DE': { name: '<b>Beratung</b>', description: '' } } }] });
    };
    get('type-duration').value = '30'; await ui.editors.types.save();
    assert.equal(location.hash, '#appointments/types/9'); assert.equal(get('type-title').textContent, '<b>Beratung</b>');
});

test('staff writes keep the account link and turn all-day absences into whole local days', async () => {
    const { ui, api, get } = setup(async () => state()); await ui.load('#appointments/staff/7');
    assert.equal(get('staff-form').hidden, false); assert.equal(get('absence-form').hidden, false);
    assert.deepEqual(ui.editors.staff.payload().typeIds, [4]);
    get('absence-allDay').checked = true; get('absence-start').value = '2026-12-28'; get('absence-end').value = '2026-12-31';
    let sent; api.request = async (path, payload) => { sent = [path, payload]; return state({ staff: [{ ...member, absences: [{ id: 1, start: '2026-12-28T00:00', end: '2027-01-01T00:00', note: '' }] }] }); };
    await ui.editors.staff.addAbsence();
    assert.deepEqual(sent, ['/api/v1/admin/appointments/staff/7/absences', { start: '2026-12-28T00:00', end: '2027-01-01T00:00', note: '' }]);
    assert.match(get('absences').children[0].children[0].textContent, /28\.12\.2026 bis .*31\.12\.2026, ganztägig/);
    assert.equal(get('absence-start').value, '');
});

const booking = (extra = {}) => ({ id: 31, version: 2, status: 'confirmed', start: '2026-12-07T09:00', end: '2026-12-07T09:30', startsAt: '2026-12-07T08:00:00+00:00',
    type: { id: 4, name: 'Erstgespräch' }, staff: { id: 7, name: 'Anna Berg' }, location: 'Praxis', name: 'Vera Gast', email: 'vera@example.org',
    phone: '', message: '', locale: 'de-DE', note: '', createdAt: '2026-12-01T10:00:00+00:00', ...extra });
const listing = (bookings, mail = { configured: true, cancelLinks: true }) => ({ timezone: 'Europe/Berlin', from: '2026-12-07', to: '2026-12-20', bookings, mail,
    staff: [{ id: 7, name: 'Anna Berg' }, { id: 8, name: 'Ben Kurz' }], types: [{ id: 4, name: 'Erstgespräch' }] });

test('bookings are the default tab, grouped by day, with filters and a mail warning', async () => {
    const paths = [];
    const { ui, get } = setup(async path => { paths.push(path); return path.includes('/bookings') ? listing([booking(), booking({ id: 32, start: '2026-12-08T10:00', end: '2026-12-08T10:30', status: 'no_show' })], { configured: false, cancelLinks: true }) : state(); });
    await ui.load('#appointments');
    assert.equal(get('bookings').hidden, false); assert.equal(get('tab-bookings').attributes['aria-current'], 'page');
    assert.match(paths[1], /^\/api\/v1\/admin\/appointments\/bookings\?from=\d{4}-\d\d-\d\d&to=\d{4}-\d\d-\d\d$/);
    assert.equal(get('booking-days').children.length, 2); assert.equal(get('bookings-empty').hidden, true);
    assert.match(get('booking-days').children[0].children[1].children[0].children[0].textContent, /^09:00–09:30 · Vera Gast/);
    assert.equal(get('mail-warning').hidden, false); assert.match(get('mail-warning').textContent, /SMTP/);
    assert.equal(get('booking-staff').children.length, 3);
    get('booking-staff').value = '8'; await ui.editors.bookings.loadList(); assert.match(paths.at(-1), /staff=8/);
});

test('a booking detail offers cancel, reassignment and a versioned note; conflicts keep the note', async () => {
    let sent;
    const { ui, api, get } = setup(async path => path.endsWith('/bookings/31') ? { booking: booking(), candidates: [{ id: 8, name: 'Ben Kurz' }], cancelHours: 24 }
        : path.includes('/bookings') ? listing([booking()]) : state());
    await ui.load('#appointments/bookings/31');
    assert.equal(get('booking-detail').hidden, false); assert.equal(get('booking-cancel').hidden, false); assert.equal(get('booking-confirm').hidden, true);
    assert.equal(get('booking-assignee').children[0].textContent, 'Ben Kurz');
    api.request = async (path, payload) => { sent = [path, payload]; return { booking: booking({ version: 3, staff: { id: 8, name: 'Ben Kurz' } }), candidates: [], cancelHours: 24 }; };
    get('booking-assignee').value = '8'; await ui.editors.bookings.assign();
    assert.deepEqual(sent, ['/api/v1/admin/appointments/bookings/31/assign', { version: 2, staffId: 8 }]);
    assert.equal(get('booking-assign-empty').hidden, false); assert.equal(get('success').hidden, false);
    get('booking-note').value = 'Rückruf'; get('booking-note').events.input();
    api.request = async () => { throw Object.assign(new Error('Geändert'), { status: 409 }); };
    await ui.editors.bookings.saveNote();
    assert.equal(ui.dirty, true); assert.equal(get('reload').hidden, false); assert.equal(get('booking-note').value, 'Rückruf');
    api.request = async (path, payload) => { sent = [path, payload]; return { booking: booking({ version: 4, status: 'cancelled_by_staff' }), candidates: [], cancelHours: 24 }; };
    await ui.editors.bookings.cancel();
    assert.deepEqual(sent, ['/api/v1/admin/appointments/bookings/31/cancel', { version: 3 }]);
    assert.equal(get('booking-cancel').hidden, true); assert.equal(get('booking-assign-form').hidden, true);
});
