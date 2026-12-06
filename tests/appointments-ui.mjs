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

test('routes map tabs and ids, unknown routes fall back to opening hours', () => {
    assert.deepEqual(appointmentRoute('#appointments'), { tab: 'hours', id: '' });
    assert.deepEqual(appointmentRoute('#appointments/types/new'), { tab: 'types', id: 'new' });
    assert.deepEqual(appointmentRoute('#appointments/staff/12'), { tab: 'staff', id: 12 });
    assert.deepEqual(appointmentRoute('#appointments/staff/0'), { tab: 'hours', id: '' });
});

test('loading, failure with retry and the loaded opening hours are visible', async () => {
    let complete; const { ui, api, get } = setup(() => new Promise(resolve => { complete = resolve; }));
    const loading = ui.load('#appointments'); assert.equal(get('loading').hidden, false); assert.equal(get('hours').hidden, true);
    complete(state()); await loading;
    assert.equal(get('loading').hidden, true); assert.equal(get('hours').hidden, false); assert.equal(get('types').hidden, true);
    assert.equal(get('tab-hours').attributes['aria-current'], 'page');
    assert.deepEqual(ui.editors.hours.payload().intervals, [{ weekday: 1, start: '09:00', end: '12:00' }, { weekday: 6, start: '10:00', end: '24:00' }]);
    api.request = async () => { throw new Error('Offline'); };
    await ui.load('#appointments'); assert.equal(get('error').hidden, false); assert.equal(get('retry').hidden, false);
    api.request = async () => state(); await ui.retry(); assert.equal(get('error').hidden, true);
});

test('saving hours sends the revision once and keeps edits on a conflict', async () => {
    const { ui, api, get } = setup(async () => state()); await ui.load('#appointments');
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
