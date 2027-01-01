/** Buttons that lead to another funnel instead of an address, and the numbers of the ways between funnels. */
import { field, number } from './funnel-dom.js';

const PREFIX = 'funnel:';

/** The id of the funnel a button target names, or ''. */
export const targetId = url => (String(url ?? '').startsWith(PREFIX) ? String(url).slice(PREFIX.length) : '');

/** The funnels this one may lead to: the others of its language. */
export const otherFunnels = funnel => (funnel.targets ?? []).filter(item => item.id !== funnel.id && item.locale === funnel.locale);

/** Name of a funnel among the choices. */
export const funnelName = (funnel, id) => (funnel.targets ?? []).find(item => item.id === id)?.name ?? 'Gelöschter Funnel';

const note = item => [item.published ? '' : 'Entwurf', item.page ? '' : 'ohne Seite'].filter(Boolean).join(', ');

/** Options of a funnel select. */
export const funnelOptions = funnel => otherFunnels(funnel).map(item => [item.id, note(item) ? `${item.name} (${note(item)})` : item.name]);

/**
 * Where a button leads: another funnel, chosen from a list, or else an address typed in. `options`: id (of the
 * controls), value, error, label (of the address) and change(value).
 */
export function targetFields(ctx, { id, value, error, label, change }) {
    const chosen = targetId(value);
    const known = funnelOptions(ctx.funnel);
    const missing = chosen && !known.some(([key]) => key === chosen) ? [[chosen, funnelName(ctx.funnel, chosen)]] : [];
    const select = field(`${id}-funnel`, 'Wohin führt der Button?', {
        kind: 'select', value: chosen, error: chosen ? error : '', choices: [['', 'Zu einer Adresse'], ...known.map(([key, text]) => [key, `Zum Funnel „${text}“`]), ...missing],
        change: next => ctx.edit(() => change(next ? `${PREFIX}${next}` : ''), true),
    });
    if (chosen) return [select];
    return [select, field(id, label, { value, error, change: next => ctx.edit(() => change(next)) })];
}

const WAYS = { goal: 'Ziel', welcome: 'Angebot nach dem Eintragen', after: 'nach dem Follow-up' };

/** "12 Besucher, 4 eingetragen, 3 bestätigt, 2 übernommen" of one way between two funnels. */
export function wayNumbers(way) {
    const moved = way.handovers ? `, ${number(way.handovers)} übernommen` : '';
    return `${number(way.views)} Besucher, ${number(way.requests)} eingetragen, ${number(way.confirmations)} bestätigt${moved}`;
}

/** The ways a transition is set up, as words. */
export const wayNames = way => way.via.map(key => WAYS[key]).join(', ') || 'nicht mehr verbunden';

/** Lines of the transitions of one direction; `only` keeps those set up through these ways. */
export function wayLines(funnel, direction, only = null) {
    const ways = (funnel.transitions?.[direction] ?? []).filter(way => !only || way.via.some(key => only.includes(key)));
    return ways.map(way => `${direction === 'in' ? 'aus Funnel' : 'zu Funnel'} „${way.name}“: ${wayNumbers(way)}`);
}
