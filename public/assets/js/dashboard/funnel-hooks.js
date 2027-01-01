/** The hooks of a funnel (entry messages, the first is the standard one): changing the list and comparing their numbers. */
import { nodeOf } from './funnel-model.js';
import { SAMPLE } from './funnel-flow.js';

/** Most hooks of one funnel. */
export const MAX_HOOKS = 10;

/** The hooks in their order; the first is the standard hook. */
export const hooksOf = funnel => nodeOf(funnel, 'optin')?.settings?.hooks ?? [];

const put = (funnel, hooks) => {
    const node = nodeOf(funnel, 'optin');
    node.settings = { ...node.settings, hooks };
};

/** Adds a hook with its own id; `fresh` opens it in the panel until it is saved. */
export function addHook(funnel, random = Math.random) {
    const hooks = hooksOf(funnel);
    if (hooks.length >= MAX_HOOKS) return null;
    const hook = { id: Math.floor(random() * 0xffffffff).toString(16).padStart(8, '0'), name: `Aufhänger ${hooks.length + 1}`, heading: '', intro: '', url: '', fresh: true };
    put(funnel, [...hooks, hook]);
    return hook;
}

/** Removes a hook; the last one stays. Its past numbers count for the standard hook. */
export function removeHook(funnel, id) {
    const hooks = hooksOf(funnel);
    if (hooks.length > 1) put(funnel, hooks.filter(hook => hook.id !== id));
}

/** Moves a hook one place up (-1) or down (1). */
export function moveHook(funnel, index, by) {
    const hooks = [...hooksOf(funnel)];
    const other = index + by;
    if (!hooks[index] || !hooks[other]) return;
    [hooks[index], hooks[other]] = [hooks[other], hooks[index]];
    put(funnel, hooks);
}

/** Views, sign-ups with rate, confirmations and goal clicks per hook, for all sources or one. Unknown ids count for the first. */
export function hookNumbers(funnel, source = '') {
    const rows = hooksOf(funnel).map(hook => ({ hook, views: 0, requests: 0, confirmations: 0, nextSteps: 0, rate: null }));
    for (const [origin, perHook] of Object.entries(funnel.hookStats ?? {})) {
        if (source && origin !== source) continue;
        for (const [id, counts] of Object.entries(perHook)) {
            const row = rows.find(item => item.hook.id === id) ?? rows[0];
            if (!row) continue;
            for (const key of ['views', 'requests', 'confirmations', 'nextSteps']) row[key] += counts[key] ?? 0;
        }
    }
    for (const row of rows) row.rate = row.views > 0 ? Math.round(Math.min(row.requests, row.views) / row.views * 1000) / 10 : null;
    return rows;
}

/** True once enough people saw a hook to judge its sign-up rate. */
export const enough = row => row.views >= SAMPLE;

/** The id of the hook with the best sign-up rate among those with enough data; "" while fewer than two have it or they tie. */
export function bestHook(rows) {
    const judged = rows.filter(enough).sort((a, b) => b.rate - a.rate);
    return judged.length > 1 && judged[0].rate > judged[1].rate ? judged[0].hook.id : '';
}
