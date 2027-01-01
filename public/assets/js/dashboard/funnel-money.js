/** Money and verdicts of a funnel as the dashboard writes them. */
import { el } from './funnel-dom.js';

const VERDICTS = {
    pays: ['Trägt sich', 'active'], loses: ['Trägt sich nicht', 'error'], few: ['Zu wenig Daten', 'scheduled'],
    nocost: ['Keine Kosten erfasst', 'draft'], novalue: ['Wert je Kunde fehlt', 'draft'],
};

/** An amount in the currency of the funnel; "–" without one. */
export function money(value, currency = 'EUR') {
    return value === null || value === undefined ? '–' : new Intl.NumberFormat('de-DE', { style: 'currency', currency }).format(value);
}

/** The words of a verdict. */
export const verdictText = verdict => (VERDICTS[verdict] ?? VERDICTS.few)[0];

/** The verdict as a badge. */
export function verdictBadge(verdict) {
    const badge = el('span', 'campaign-state', verdictText(verdict));
    badge.setAttribute('data-status', (VERDICTS[verdict] ?? VERDICTS.few)[1]);
    return badge;
}

/** One sentence that says why: cost per customer against revenue per customer. */
export function reason(row, economics) {
    const note = economics.estimated ? ' (geschätzt)' : '';
    if (row.verdict === 'nocost') return 'Erfasse, was du in diesem Zeitraum ausgegeben hast.';
    if (row.verdict === 'novalue') return 'Trage Auftragswert und Abschlussquote ein.';
    if (row.verdict === 'few') return 'Ab 5 erreichten Zielen oder 30 bestätigten Kontakten gibt es ein Urteil.';
    if (!row.customers) return `${money(row.cost, economics.currency)} ausgegeben, noch kein Kunde${note}.`;
    return `Kosten je Kunde ${money(row.cpa, economics.currency)} gegen Umsatz je Kunde ${money(row.aov, economics.currency)}${note}.`;
}
