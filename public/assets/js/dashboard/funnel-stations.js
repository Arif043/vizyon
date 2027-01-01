/** The funnel counted in people only: one station after the other, each with its rate and the judgement against its guide value. */
import { SAMPLE, bookings, totals, transition } from './funnel-flow.js';
import { mails, nodeOf, hasGoalButton } from './funnel-model.js';

/** Guide values in percent: [lowest that is fine, as written]. */
export const GUIDES = { confirm: [20, '20'], thanks: [60, '60'], goal: [10, '10'], sales: [1, '1–5'], sale: [10, '10–15'], bump: [20, '20'], upsell: [3, '3–15'], downsell: [3, '3–15'] };

/** Rate of `count` among `before` with "good", "weak" or "" (not judged: no guide or too few people). */
export function judge(count, before, guide) {
    const { rate } = transition({ before, count }, 'before', 'count');
    const [least, text] = GUIDES[guide] ?? [null, ''];
    const judged = rate !== null && least !== null && before >= SAMPLE;
    return { guide: text, least, before, count, rate, state: judged ? (rate < least ? 'weak' : 'good') : '' };
}

const station = (key, label, count, result = {}) => ({ key, label, count, rate: null, state: '', guide: '', least: null, before: 0, ...result });

/** A station measured against the people of an earlier number. */
const after = (key, label, count, before, guide = '') => station(key, label, count, judge(count, before, guide));

/** The stations of a funnel, for all sources or one. */
export function stations(funnel, source = '') {
    const sum = totals(funnel, source);
    const of = key => sum[key] ?? 0;
    const visitors = station('visitors', 'Besucher', of('optin'));
    if (funnel.sale) return [visitors, ...saleStations(funnel, of)];
    const signed = [after('confirm', 'Eingetragen', of('confirm'), of('optin'), 'confirm'), after('thanks', 'Bestätigt', of('thanks'), of('confirm'), 'thanks')];
    const rest = funnel.application ? applicationStations(funnel, source, of) : [goalStation(funnel, source, of)];
    return [visitors, ...signed, ...rest];
}

/** An appointment goal counts bookings; its clicks are still judged. Every other goal counts clicks. */
function goalStation(funnel, source, of) {
    const node = nodeOf(funnel, 'goal');
    const label = node?.title || 'Ziel';
    const booked = bookings(funnel, source);
    const appointment = funnel.economics?.settings.basis !== 'click' && (booked > 0 || /termin/i.test(node?.settings?.url ?? ''));
    if (!hasGoalButton(funnel) && !of('goal') && !booked) return station('goal', label, null);
    if (!appointment) return after('goal', label, of('goal'), of('thanks'), 'goal');
    const clicks = judge(of('goal'), of('thanks'), 'goal');
    return { ...after('goal', label, booked, of('thanks')), unit: 'gebucht', also: { ...clicks, key: 'goal', unit: 'klicken weiter' } };
}

function applicationStations(funnel, source, of) {
    const won = Object.entries(funnel.application.won ?? {}).reduce((all, [id, count]) => all + (!source || id === source ? count : 0), 0);
    const booked = bookings(funnel, source);
    return [after('applied', 'Beworben', of('applied'), of('thanks')), after('qualified', 'Geeignet', of('qualified'), of('applied')),
        after('booked', 'Gebucht', booked, of('qualified')), after('won', 'Gewonnen', won, booked)];
}

function saleStations(funnel, of) {
    const sale = funnel.sale;
    const paid = { ...after('sale', 'Bezahlt', of('sale'), of('order'), 'sale'), also: { ...judge(of('sale'), of('optin'), 'sales'), key: 'sales', unit: 'aller Besucher' } };
    const extra = (key, label) => (sale[`${key}Product`] || of(key) ? [{ ...after(key, label, of(key), of('sale'), key), unit: 'der Käufer' }] : []);
    return [after('order', 'Bestellmaske geöffnet', of('order'), of('optin')), paid,
        ...extra('bump', 'Zusatzangebot'), ...extra('upsell', 'Upsell'), ...extra('downsell', 'Downsell')];
}

/** How many e-mails the series has and how many contacts got the last one. */
export function series(funnel, source = '') {
    const count = mails(funnel).sent.length;
    return { count, finished: count ? totals(funnel, source)[`m${count - 1}`] ?? 0 : 0 };
}
