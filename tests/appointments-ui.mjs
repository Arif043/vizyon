import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fixture } from './Feature/Content/ui-fixture.mjs';
import { Appointments, appointmentRoute } from '../public/assets/js/dashboard/appointments.js';
import { slotEnd } from '../public/assets/js/dashboard/appointment-plan.js';
import { dialogs } from '../public/assets/js/dashboard/action-dialog.js';
import { calendarRange, shiftAnchor, rangeLabel } from '../public/assets/js/dashboard/appointment-calendar.js';

const type = { id: 4, version: 2, texts: { 'de-DE': { name: 'Erstgespräch', description: '' } }, duration: 45,
    leadMinutes: 240, windowDays: 60, position: 0, location: 'Praxis', active: true };
const slots = [{ id: 11, weekday: 1, start: '09:00', typeId: 4 }, { id: 12, weekday: 1, start: '10:00', typeId: 4 }];
const state = (extra = {}) => ({ timezone: 'Europe/Berlin', locales: ['de-DE', 'en-GB'], defaultLocale: 'de-DE',
    types: [type], slots, closures: [], feedUrl: null,
    settings: { cancelHours: 24, reminderHours: 48, retentionMonths: 6, openPerEmail: 3, notifyEmail: '', version: 0, sender: null, mailConfigured: false, cancelLinks: true }, ...extra });

function setup(request) {
    const { root, api } = fixture(request);
    const ui = new Appointments(root, api);
    return { ui, api, get: key => root.querySelector(`#appointment-${key}`) };
}

test('routes map tabs and ids, unknown routes fall back to bookings', () => {
    assert.deepEqual(appointmentRoute('#appointments'), { tab: 'bookings', id: '' });
    assert.deepEqual(appointmentRoute('#appointments/plan'), { tab: 'plan', id: '' });
    assert.deepEqual(appointmentRoute('#appointments/settings'), { tab: 'settings', id: '' });
    assert.deepEqual(appointmentRoute('#appointments/bookings/31'), { tab: 'bookings', id: 31 });
    assert.deepEqual(appointmentRoute('#appointments/types/new'), { tab: 'types', id: 'new' });
    assert.deepEqual(appointmentRoute('#appointments/hours'), { tab: 'bookings', id: '' });
    assert.deepEqual(appointmentRoute('#appointments/staff/12'), { tab: 'bookings', id: '' });
});

test('loading, failure with retry and the loaded weekly plan are visible', async () => {
    let complete; const { ui, api, get } = setup(() => new Promise(resolve => { complete = resolve; }));
    const loading = ui.load('#appointments/plan'); assert.equal(get('loading').hidden, false); assert.equal(get('plan').hidden, true);
    complete(state()); await loading;
    assert.equal(get('loading').hidden, true); assert.equal(get('plan').hidden, false); assert.equal(get('types').hidden, true);
    assert.equal(get('tab-plan').attributes['aria-current'], 'page');
    const monday = get('week').children[0];
    assert.equal(get('week').children.length, 7); assert.equal(monday.children[1].children.length, 2);
    assert.equal(monday.children[1].children[0].children[0].textContent, '09:00–09:45 · Erstgespräch');
    assert.equal(get('week').children[1].children[1].textContent, 'Keine Slots'); assert.equal(get('slot-add').disabled, false);
    api.request = async () => { throw new Error('Offline'); };
    await ui.load('#appointments/plan'); assert.equal(get('error').hidden, false); assert.equal(get('retry').hidden, false);
    api.request = async () => state(); await ui.retry(); assert.equal(get('error').hidden, true);
});

test('slot ends are computed from the type duration', () => {
    assert.equal(slotEnd('09:00', 45), '09:45'); assert.equal(slotEnd('23:15', 45), '24:00'); assert.equal(slotEnd('08:50', 70), '10:00');
});

test('adding a slot sends weekday, start and type once; an overlap stays at the field', async () => {
    const { ui, api, get } = setup(async () => state()); await ui.load('#appointments/plan');
    get('slot-weekday').value = '3'; get('slot-start').value = '14:00'; get('slot-typeId').value = '4';
    let calls = 0, sent, complete;
    api.request = async (path, payload) => { calls++; sent = [path, payload]; return new Promise(resolve => { complete = resolve; }); };
    const saving = ui.editors.plan.addSlot(); await ui.editors.plan.addSlot(); assert.equal(calls, 1);
    assert.deepEqual(sent, ['/api/v1/admin/appointments/slots', { weekday: 3, start: '14:00', typeId: 4 }]);
    complete(state({ slots: [...slots, { id: 13, weekday: 3, start: '14:00', typeId: 4 }] })); await saving;
    assert.equal(get('success').hidden, false); assert.equal(get('slot-start').value, '');
    assert.equal(get('week').children[2].children[1].children.length, 1);
    get('slot-start').value = '09:30';
    api.request = async () => { throw Object.assign(new Error('Bitte die markierten Felder prüfen.'), { status: 422, fields: { start: 'Diesen Slot gibt es schon.' } }); };
    await ui.editors.plan.addSlot();
    assert.equal(get('slot-start-error').textContent, 'Diesen Slot gibt es schon.'); assert.equal(get('slot-start').attributes['aria-invalid'], 'true');
    assert.equal(get('error-fields').children[0].textContent, 'Beginn: Diesen Slot gibt es schon.'); assert.equal(get('slot-start').value, '09:30');
});

test('without types no slot can be added; deleting a slot asks first', async () => {
    const empty = setup(async () => state({ types: [], slots: [] })); await empty.ui.load('#appointments/plan');
    assert.equal(empty.get('slot-add').disabled, true); assert.equal(empty.get('slot-types').hidden, false);
    const { ui, api, get } = setup(async () => state()); await ui.load('#appointments/plan');
    const sent = []; api.request = async path => { sent.push(path); return state({ slots: [slots[1]] }); };
    dialogs.confirm = () => false; await ui.editors.plan.deleteSlot(slots[0], 'Montag'); assert.equal(sent.length, 0);
    dialogs.confirm = () => true; await ui.editors.plan.deleteSlot(slots[0], 'Montag');
    assert.deepEqual(sent, ['/api/v1/admin/appointments/slots/11/delete']); assert.equal(get('week').children[0].children[1].children.length, 1);
});

test('blocking a date offers the slots of its weekday and lists the blocked dates', async () => {
    const { ui, api, get } = setup(async () => state()); await ui.load('#appointments/plan');
    assert.equal(get('closures-empty').hidden, false); assert.equal(get('closure-slotId').children.length, 1);
    get('closure-date').value = '2026-12-14'; get('closure-date').events.change();
    assert.equal(get('closure-slotId').children.length, 3); assert.equal(get('closure-slotId').children[2].textContent, 'Nur 10:00–10:45 · Erstgespräch');
    get('closure-slotId').value = '12'; get('closure-note').value = 'Fortbildung';
    let sent; api.request = async (path, payload) => { sent = [path, payload]; return state({ closures: [{ id: 5, date: '2026-12-14', slotId: 12, note: 'Fortbildung' }] }); };
    await ui.editors.plan.addClosure();
    assert.deepEqual(sent, ['/api/v1/admin/appointments/closures', { date: '2026-12-14', slotId: 12, note: 'Fortbildung' }]);
    assert.equal(get('closures-empty').hidden, true); assert.equal(get('closure-date').value, '');
    assert.match(get('closures').children[0].children[0].textContent, /14\.12\.2026 · 10:00–10:45 · Erstgespräch · Fortbildung/);
    dialogs.confirm = () => true; await ui.editors.plan.deleteClosure({ id: 5, date: '2026-12-14' });
    assert.equal(sent[0], '/api/v1/admin/appointments/closures/5/delete');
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
        assert.equal('slotInterval' in payload || 'staffIds' in payload, false);
        return state({ types: [type, { ...type, id: 9, texts: { 'de-DE': { name: '<b>Beratung</b>', description: '' } } }] });
    };
    get('type-duration').value = '30'; await ui.editors.types.save();
    assert.equal(location.hash, '#appointments/types/9'); assert.equal(get('type-title').textContent, '<b>Beratung</b>');
});

test('calendar address in the settings: create, copy, replace after confirmation and delete; without WEBSITE_ORIGIN it cannot be created', async () => {
    const url = 'https://praxis.example/api/v1/appointments/feeds/abc.ics';
    const { ui, api, get } = setup(async () => state()); await ui.load('#appointments/settings');
    assert.equal(get('feed-field').hidden, true); assert.equal(get('feed-copy').hidden, true);
    assert.equal(get('feed-renew').textContent, 'Adresse erstellen'); assert.equal(get('feed-renew').disabled, false);
    const sent = []; api.request = async (path, payload) => { sent.push([path, payload]); return state({ feedUrl: path.endsWith('/delete') ? null : url }); };
    await ui.editors.settings.feed.renew();
    assert.deepEqual(sent.at(-1), ['/api/v1/admin/appointments/feed', {}]);
    assert.equal(get('feed-url').value, url); assert.equal(get('feed-copy').hidden, false); assert.equal(get('feed-renew').textContent, 'Neue Adresse erstellen');
    const copied = []; Object.defineProperty(globalThis, 'navigator', { configurable: true, value: { clipboard: { writeText: async value => copied.push(value) } } });
    await ui.editors.settings.feed.copy(); assert.deepEqual(copied, [url]); assert.match(get('feed-status').textContent, /kopiert/);
    dialogs.confirm = () => false; await ui.editors.settings.feed.renew(); assert.equal(sent.length, 1);
    dialogs.confirm = () => true; await ui.editors.settings.feed.remove();
    assert.deepEqual(sent.at(-1), ['/api/v1/admin/appointments/feed/delete', {}]); assert.equal(get('feed-field').hidden, true);
    const offline = setup(async () => state({ settings: { ...state().settings, cancelLinks: false } })); await offline.ui.load('#appointments/settings');
    assert.equal(offline.get('feed-origin').hidden, false); assert.equal(offline.get('feed-renew').disabled, true);
});

const booking = (extra = {}) => ({ id: 31, version: 2, status: 'confirmed', start: '2026-12-07T09:00', end: '2026-12-07T09:30', startsAt: '2026-12-07T08:00:00+00:00',
    type: { id: 4, name: 'Erstgespräch' }, location: 'Praxis', name: 'Vera Gast', email: 'vera@example.org',
    phone: '', message: '', locale: 'de-DE', note: '', createdAt: '2026-12-01T10:00:00+00:00', ...extra });
const range = path => ({ from: /from=([\d-]+)/.exec(path)[1], to: /to=([\d-]+)/.exec(path)[1] });
const listing = (bookings, mail = { configured: true, cancelLinks: true }) => ({ timezone: 'Europe/Berlin', from: '2026-12-07', to: '2026-12-20', bookings, mail,
    types: [{ id: 4, name: 'Erstgespräch' }] });

test('bookings are the default tab, grouped by day, with filters and a mail warning', async () => {
    const paths = [];
    const { ui, get } = setup(async path => { paths.push(path); return path.includes('/bookings') ? listing([booking(), booking({ id: 32, start: '2026-12-08T10:00', end: '2026-12-08T10:30', status: 'no_show' })], { configured: false, cancelLinks: true }) : state(); });
    await ui.load('#appointments');
    assert.equal(get('bookings').hidden, false); assert.equal(get('tab-bookings').attributes['aria-current'], 'page');
    assert.match(paths[1], /^\/api\/v1\/admin\/appointments\/bookings\?from=\d{4}-\d\d-\d\d&to=\d{4}-\d\d-\d\d$/);
    assert.equal(get('booking-days').children.length, 2); assert.equal(get('bookings-empty').hidden, true);
    assert.match(get('booking-days').children[0].children[1].children[0].children[0].textContent, /^09:00–09:30 · Vera Gast/);
    assert.equal(get('mail-warning').hidden, false); assert.match(get('mail-warning').textContent, /SMTP/);
    assert.equal(get('booking-type').children.length, 2);
    get('booking-type').value = '4'; await ui.editors.bookings.loadList(); assert.match(paths.at(-1), /type=4/);
});

test('a booking detail offers cancel and a versioned note; conflicts keep the note', async () => {
    let sent;
    const { ui, api, get } = setup(async path => path.endsWith('/bookings/31') ? { booking: booking({ version: 3 }), cancelHours: 24 }
        : path.includes('/bookings') ? listing([booking()]) : state());
    await ui.load('#appointments/bookings/31');
    assert.equal(get('booking-detail').hidden, false); assert.equal(get('booking-cancel').hidden, false); assert.equal(get('booking-confirm').hidden, true);
    get('booking-note').value = 'Rückruf'; get('booking-note').events.input();
    api.request = async () => { throw Object.assign(new Error('Geändert'), { status: 409 }); };
    await ui.editors.bookings.saveNote();
    assert.equal(ui.dirty, true); assert.equal(get('reload').hidden, false); assert.equal(get('booking-note').value, 'Rückruf');
    api.request = async (path, payload) => { sent = [path, payload]; return { booking: booking({ version: 4, status: 'cancelled_by_staff' }), cancelHours: 24 }; };
    get('booking-cancel').events.click(); assert.equal(get('booking-cancel-form').hidden, false); assert.equal(get('booking-cancel').attributes['aria-expanded'], 'true');
    get('booking-reason').value = ' Krankheit '; await ui.editors.bookings.cancel();
    assert.deepEqual(sent, ['/api/v1/admin/appointments/bookings/31/cancel', { version: 3, reason: 'Krankheit' }]); assert.equal(get('booking-cancel-form').hidden, true);
    assert.equal(get('booking-cancel').hidden, true);
});

test('calendar ranges cover whole weeks from Monday and whole months', () => {
    assert.deepEqual(calendarRange('week', '2026-12-10'), { from: '2026-12-07', to: '2026-12-13' });
    assert.deepEqual(calendarRange('month', '2026-12-10'), { from: '2026-12-01', to: '2026-12-31' });
    assert.deepEqual(calendarRange('month', '2027-02-14'), { from: '2027-02-01', to: '2027-02-28' });
    assert.equal(shiftAnchor('month', '2026-12-31', 1), '2027-01-01'); assert.equal(shiftAnchor('week', '2026-12-10', -1), '2026-12-03');
    assert.equal(rangeLabel('month', { from: '2026-12-01', to: '2026-12-31' }), 'Dezember 2026');
});

test('week and month views load their period, list every day and open a day as a list', async () => {
    const paths = [];
    const { ui, get } = setup(async path => { paths.push(path); return path.includes('/bookings') ? { ...listing([booking(), booking({ id: 33, anonymized: true, name: '', status: 'cancelled_by_customer' })]), ...range(path) } : state(); });
    await ui.load('#appointments'); ui.editors.bookings.anchor = '2026-12-10';
    await ui.editors.bookings.setView('week');
    assert.match(paths.at(-1), /from=2026-12-07&to=2026-12-13/); assert.equal(get('booking-split').dataset.view, 'calendar');
    assert.equal(get('booking-nav').hidden, false); assert.equal(get('booking-from-field').hidden, true); assert.equal(get('view-week').attributes['aria-pressed'], 'true');
    const week = get('booking-calendar').children[0]; assert.equal(week.children.length, 7); assert.equal(get('booking-days').hidden, true);
    assert.equal(week.children[0].children[1].children.length, 2); assert.equal(week.children[1].children[1].textContent, 'Keine Buchungen');
    assert.equal(week.children[0].children[1].children[1].children[0].children[1].textContent, 'Anonymisiert');
    await ui.editors.bookings.shift(1); assert.match(paths.at(-1), /from=2026-12-14&to=2026-12-20/);
    await ui.editors.bookings.setView('month'); assert.match(paths.at(-1), /from=2026-12-01&to=2026-12-31/);
    const month = get('booking-calendar').children[0]; assert.equal(month.children.length, 7 + 1 + 31);
    const monday = month.children[7 + 1 + 6]; assert.match(monday.children[0].attributes['aria-label'], /Montag, 7\. Dezember: 2 Buchungen/);
    await monday.children[0].events.click(); assert.match(paths.at(-1), /from=2026-12-07&to=2026-12-07/);
    assert.equal(get('booking-split').dataset.view, 'overview'); assert.equal(get('booking-calendar').hidden, true);
});

test('the settings tab shows the rules and the sender and saves them versioned', async () => {
    const { ui, api, get } = setup(async () => state()); await ui.load('#appointments/settings');
    assert.equal(get('settings').hidden, false); assert.equal(get('settings-reminderHours').value, '48');
    assert.match(get('sender').children[1].textContent, /MAIL_FROM fehlt/);
    get('settings-cancelHours').value = '12'; get('settings-form').events.input(); assert.equal(get('settings-dirty').hidden, false);
    let sent; api.request = async (path, payload) => { sent = [path, payload]; return state({ settings: { ...state().settings, cancelHours: 12, version: 1 } }); };
    await ui.editors.settings.save();
    assert.deepEqual(sent, ['/api/v1/admin/appointments/settings', { version: 0, notifyEmail: '', cancelHours: 12, reminderHours: 48, retentionMonths: 6, openPerEmail: 3 }]);
    assert.equal(ui.dirty, false); assert.equal(ui.editors.settings.version, 1);
    api.request = async () => { throw Object.assign(new Error('Bitte prüfen.'), { status: 422, fields: { retentionMonths: 'Bitte 1 bis 60.' } }); };
    await ui.editors.settings.save(); assert.equal(get('settings-retentionMonths-error').textContent, 'Bitte 1 bis 60.');
});
