/** The cards of an application funnel between the thank-you page and the follow-up. */
import { bookings, totals, transition } from './funnel-flow.js';
import { number } from './funnel-dom.js';

const sumOf = (values, source) => Object.entries(values ?? {}).filter(([id]) => !source || id === source).reduce((all, [, value]) => all + value, 0);

/** Application, preparation and conversation with their numbers; `step` builds one card. */
export function applicationSteps(funnel, source, step) {
    const sum = totals(funnel, source);
    const applied = sum.applied ?? 0;
    const views = sum.apply ?? 0;
    const rate = views ? ` (${number(transition({ apply: views, applied }, 'apply', 'applied').rate ?? 0)} %)` : '';
    const questions = funnel.application.questions.length;
    return [
        step('apply', 'Bewerbung', `${number(applied)} beworben`, [`${number(views)} Aufrufe${rate}`, `${number(sum.qualified ?? 0)} geeignet`, `${questions} ${questions === 1 ? 'Frage' : 'Fragen'}`]),
        step('prepare', 'Vorbereitung', `${number(sum.prepare ?? 0)} Aufrufe`),
        step('call', 'Gespräch', `${number(bookings(funnel, source))} gebucht`, [`${number(sumOf(funnel.application.won, source))} gewonnen`, 'Bewerbungen ansehen und entscheiden']),
    ];
}
