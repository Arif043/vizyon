/** Numbers of a funnel: how many people reached each step, and how many each transition lost. */

const BENCHMARKS = { 'optin>confirm': 20, 'confirm>thanks': 60, 'thanks>goal': 10 };
/** People a step or hook needs before its rate is judged. */
export const SAMPLE = 30;

/** People per step, for all sources or for one of them. */
export function totals(funnel, source = '') {
    const sum = {};
    for (const [origin, row] of Object.entries(funnel.stats ?? {})) {
        if (source && origin !== source) continue;
        for (const [id, count] of Object.entries(row)) sum[id] = (sum[id] ?? 0) + count;
    }
    return sum;
}

/** Appointments booked, for all sources or one. */
export function bookings(funnel, source = '') {
    return Object.entries(funnel.booked ?? {}).reduce((all, [from, count]) => all + (!source || from === source ? count : 0), 0);
}

/** Volume, rate and loss between two steps; `rate` is null while nobody reached the first. */
export function transition(sum, from, to) {
    const before = sum[from] ?? 0;
    const count = sum[to] ?? 0;
    const rate = before > 0 ? Math.round(Math.min(count, before) / before * 1000) / 10 : null;
    return { before, count, rate, lost: Math.max(0, before - count), benchmark: BENCHMARKS[`${from}>${to}`] ?? null };
}

/** The first transition, from the front, below its benchmark with enough people, as "from>to"; "" when none. */
export function bottleneck(sum, offers) {
    const steps = [['optin', 'confirm'], ['confirm', 'thanks'], ...(offers ? [['thanks', 'goal']] : [])];
    const weak = steps.find(([from, to]) => {
        const stat = transition(sum, from, to);
        return stat.rate !== null && stat.before >= SAMPLE && stat.rate < stat.benchmark;
    });
    return weak ? weak.join('>') : '';
}
