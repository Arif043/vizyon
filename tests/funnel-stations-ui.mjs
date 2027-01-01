import { test } from 'node:test';
import assert from 'node:assert/strict';

const { stations } = await import('../public/assets/js/dashboard/funnel-stations.js');

const node = (id, type, settings = {}, title = id) => ({ id, type, title, x: 0, y: 0, settings });
const funnel = (stats, goal = '/angebot') => ({ id: 'a'.repeat(32), booked: {}, followUp: { sender: 'vizyon', tags: [] }, newsletter: {},
    nodes: [node('optin', 'optin', { hooks: [{ id: 'aaaaaaa1', name: 'Standard' }] }), node('thanks', 'thanks', { heading: 'H', label: 'L' }), node('goal', 'goal', { url: goal }, 'Erstgespräch')],
    edges: [{ from: 'thanks', to: 'goal' }], stats: { other: stats } });

test('stations count people with the rate to the station before', () => {
    const list = stations(funnel({ optin: 100, confirm: 40, thanks: 30, goal: 2 }));
    assert.deepEqual(list.map(item => [item.label, item.count, item.rate, item.state]),
        [['Besucher', 100, null, ''], ['Eingetragen', 40, 40, 'good'], ['Bestätigt', 30, 75, 'good'], ['Erstgespräch', 2, 6.7, 'weak']]);
});

test('below thirty people in the station before a rate is shown but not judged', () => {
    const list = stations(funnel({ optin: 29, confirm: 1 }));
    assert.deepEqual([list[1].rate, list[1].state, list[2].state], [3.4, '', '']);
});

test('an appointment goal counts bookings and still judges the clicks', () => {
    const data = funnel({ optin: 100, confirm: 60, thanks: 40, goal: 2 }, '/termin'); data.booked = { other: 1 };
    const goal = stations(data)[3];
    assert.deepEqual([goal.count, goal.unit, goal.state, goal.also.state], [1, 'gebucht', '', 'weak']);
});

