/** Numbers of a funnel: how many people reached each step, and how many each transition lost. */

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
    return { before, count, rate, lost: Math.max(0, before - count) };
}
