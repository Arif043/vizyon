/** "Nächster Schritt": the most important open matter of a funnel, as one sentence and the step that solves it. */
import { SAMPLE } from './funnel-flow.js';
import { number } from './funnel-dom.js';
import { issues } from './funnel-issues.js';
import { stations } from './funnel-stations.js';

/** Per guide value: who is counted, what too few of them do, what to look at and the step that opens it. */
const ADVICE = {
    confirm: ['Besuchern', 'tragen sich ein', 'Sieh dir die Formular-Seite an.', 'form', 'Formular-Seite öffnen'],
    thanks: ['Eingetragenen', 'bestätigen die E-Mail', 'Sieh dir die Bestätigungs-Mail an.', 'thanks', 'Bestätigung ansehen'],
    goal: ['Bestätigten', 'klicken weiter zum Ziel', 'Sieh dir die Dankeseite an.', 'thanks', 'Dankeseite öffnen'],
    sales: ['Besuchern', 'kaufen', 'Sieh dir die Verkaufsseite an.', 'form', 'Verkaufsseite öffnen'],
    sale: ['geöffneten Bestellmasken', 'werden bezahlt', 'Sieh dir die Bestellung an.', 'order', 'Bestellung öffnen'],
    bump: ['Käufern', 'nehmen das Zusatzangebot', 'Sieh dir das Zusatzangebot an.', 'order', 'Bestellung öffnen'],
    upsell: ['Käufern', 'nehmen den Upsell', 'Sieh dir den Upsell an.', 'upsell', 'Upsell öffnen'],
    downsell: ['Käufern', 'nehmen den Downsell', 'Sieh dir den Downsell an.', 'downsell', 'Downsell öffnen'],
};

/** Every judged number of the stations, also the second one of a station. */
const results = list => list.flatMap(item => [item, ...(item.also ? [item.also] : [])]).filter(item => item.guide);

const shortfall = item => (item.least - item.rate) / item.least;

function weakest(judged) {
    return judged.filter(item => item.state === 'weak').sort((a, b) => shortfall(b) - shortfall(a))[0];
}

function advice({ key, count, before }) {
    const [who, what, look, step, action] = ADVICE[key];
    const amount = count ? `Nur ${number(count)}` : 'Keiner';
    return { kind: 'weak', text: `${amount} von ${number(before)} ${who} ${what}. ${look}`, step, action, more: [] };
}

const plain = (kind, text) => ({ kind, text, step: '', action: '', more: [] });

/**
 * {kind: "issue"|"weak"|"few"|"ok", text, step, action, more}: first what is missing, then the station furthest
 * below its guide value, then "too few visitors", else all is well. `more` holds the further missing things.
 */
export function nextStep(funnel, { source = '', errors = {} } = {}) {
    const [first, ...more] = issues(funnel, errors);
    if (first) return { kind: 'issue', text: first.text, step: first.step, action: first.step ? 'Jetzt beheben' : '', more };
    const list = stations(funnel, source);
    const judged = results(list);
    const weak = weakest(judged);
    if (weak) return advice(weak);
    const visitors = list[0].count;
    if (visitors < SAMPLE) return plain('few', `Noch zu wenig Besucher für ein Urteil (${number(visitors)} von ${SAMPLE}).`);
    return plain('ok', judged.every(item => item.state) ? 'Alle Schritte liegen im Richtwert.' : 'Was sich schon bewerten lässt, liegt im Richtwert.');
}
