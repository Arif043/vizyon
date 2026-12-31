/** What the funnel tab derives from a funnel for drawing it. */
import { bottleneck, totals } from './funnel-flow.js';
import { issues } from './funnel-rules.js';

/** Numbers, warnings and the weakest connection for one source or all of them. */
export function viewOf(funnel, { source, selected, days, errors }) {
    const sum = totals(funnel, source);
    const booked = Object.entries(funnel.booked ?? {}).reduce((all, [from, count]) => all + (!source || from === source ? count : 0), 0);
    return { totals: sum, booked, issues: issues(funnel, errors), bottleneck: bottleneck(funnel, sum), selected, source, days, errors };
}

/** The line above the diagram: what is still missing. */
export function summary(funnel, errors) {
    const found = issues(funnel, errors);
    const first = [...found.global, ...Object.values(found.byNode).flat()][0];
    return { complete: found.total === 0, text: found.total === 0 ? 'Der Funnel ist vollständig.' : `${found.total} ${found.total === 1 ? 'Hinweis' : 'Hinweise'}: ${first}` };
}

/** Funnels of the overview, each with the fetched numbers of the newsletter service. */
export function withNewsletter(data) {
    return data.funnels.map(funnel => ({ ...funnel, newsletter: data.newsletter }));
}

/** The numbers a reload may replace while the diagram holds unsaved changes. */
export function numbersOf(fresh) {
    return fresh ? { stats: fresh.stats, booked: fresh.booked, clicks: fresh.clicks, test: fresh.test, newsletter: fresh.newsletter } : {};
}
