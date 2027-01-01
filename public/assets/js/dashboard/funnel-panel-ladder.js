/** Settings section "Wertleiter": the step of the funnel on the value ladder and an optional price. */
import { el, field } from './funnel-dom.js';

/** Steps of the value ladder from the bottom: key, name and what belongs there. */
export const STAGES = [
    ['lead', 'Lead', 'Kostenlos gegen die E-Mail-Adresse.'],
    ['entry', 'Einstieg', 'Das erste kleine Angebot, mit dem jemand zahlt.'],
    ['core', 'Kern', 'Dein Hauptangebot.'],
    ['premium', 'Premium', 'Das Teuerste, meist mit persönlicher Betreuung.'],
];

/** Builds the section for one funnel draft. */
export function ladderPanel(ctx) {
    const ladder = { stage: 'lead', price: null, ...ctx.funnel.ladder };
    const set = (key, value, redraw) => ctx.edit(() => { ctx.funnel.ladder = { ...ctx.funnel.ladder, [key]: value }; }, redraw);
    const stage = STAGES.find(([key]) => key === ladder.stage) ?? STAGES[0];
    return [field('funnel-stage', 'Stufe', {
        kind: 'select', value: ladder.stage, error: ctx.errors['ladder.stage'], choices: STAGES.map(([key, name]) => [key, name]),
        change: value => set('stage', value, true),
    }), el('p', 'general-hint', stage[2]), field('funnel-price', 'Preis in Euro (optional)', {
        value: ladder.price ?? '', error: ctx.errors['ladder.price'], change: value => set('price', value === '' ? null : value, false),
    })];
}
