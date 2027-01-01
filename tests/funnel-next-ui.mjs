import { test } from 'node:test';
import assert from 'node:assert/strict';

const { stations } = await import('../public/assets/js/dashboard/funnel-stations.js');
const { nextStep } = await import('../public/assets/js/dashboard/funnel-next.js');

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
    assert.equal(nextStep(data).step, 'thanks');
});

test('the next step is first what is missing', () => {
    const data = funnel({ optin: 100, confirm: 1 }, '');
    const next = nextStep(data);
    assert.deepEqual([next.kind, next.step], ['issue', 'goal']);
});

test('then the station furthest below its guide value, relative to it', () => {
    const next = nextStep(funnel({ optin: 300, confirm: 45, thanks: 9 }));
    assert.equal(next.kind, 'weak');
    assert.equal(next.text, 'Nur 9 von 45 Eingetragenen bestätigen die E-Mail. Sieh dir die Bestätigungs-Mail an.');
    assert.equal(next.step, 'thanks');
    assert.match(nextStep(funnel({ optin: 40 })).text, /^Keiner von 40 Besuchern/);
});

test('then too few visitors, else all is well', () => {
    assert.deepEqual([nextStep(funnel({ optin: 12, confirm: 1 })).kind, nextStep(funnel({ optin: 12 })).text], ['few', 'Noch zu wenig Besucher für ein Urteil (12 von 30).']);
    assert.equal(nextStep(funnel({ optin: 100, confirm: 60, thanks: 50, goal: 20 })).text, 'Alle Schritte liegen im Richtwert.');
    assert.equal(nextStep(funnel({ optin: 100, confirm: 25, thanks: 20 })).text, 'Was sich schon bewerten lässt, liegt im Richtwert.');
});
