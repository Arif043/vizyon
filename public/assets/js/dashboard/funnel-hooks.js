/** The hooks of a funnel (entry messages, the first is the standard one): changing the list and comparing their numbers. */
import { nodeOf } from './funnel-model.js';
import { SAMPLE } from './funnel-flow.js';

/** Most hooks of one funnel. */
export const MAX_HOOKS = 10;

/** How well the readers of a hook know the sender: value, short name and one sentence of help. */
export const TEMPERATURES = [
    ['', 'Temperatur offen', 'Wähle, wie gut dich die Leser dieses Aufhängers kennen.'],
    ['hot', 'Heiß', 'Kennt dich schon, etwa deine E-Mail-Liste: Sprich persönlich, wie mit einem Bekannten, und biete direkt an.'],
    ['warm', 'Warm', 'Folgt jemandem, der dich empfiehlt, oder kennt das Thema: Knüpfe an diese Empfehlung an und erzähle, was du selbst erlebt hast.'],
    ['cold', 'Kalt', 'Kennt dich noch nicht: Beginne beim Problem oder Wunsch statt beim Angebot. Oft hilft eine Brückenseite davor.'],
];

/** The short name of a temperature, "Temperatur offen" without one. */
export const temperatureName = value => (TEMPERATURES.find(([key]) => key === (value ?? '')) ?? TEMPERATURES[0])[1];

const COUNTS = ['views', 'requests', 'confirmations', 'nextSteps', 'bridgeViews', 'bridgeClicks'];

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
    const hook = { id: Math.floor(random() * 0xffffffff).toString(16).padStart(8, '0'), name: `Aufhänger ${hooks.length + 1}`, heading: '', intro: '', channelText: '', temperature: '', bridge: '', url: '', fresh: true };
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
    const rows = hooksOf(funnel).map(hook => ({ hook, ...Object.fromEntries(COUNTS.map(key => [key, 0])), rate: null }));
    for (const [origin, perHook] of Object.entries(funnel.hookStats ?? {})) {
        if (source && origin !== source) continue;
        for (const [id, counts] of Object.entries(perHook)) {
            const row = rows.find(item => item.hook.id === id) ?? rows[0];
            if (!row) continue;
            for (const key of COUNTS) row[key] += counts[key] ?? 0;
        }
    }
    for (const row of rows) row.rate = row.views > 0 ? Math.round(Math.min(row.requests, row.views) / row.views * 1000) / 10 : null;
    return rows;
}

/** Per hook its sources with visitors, most first, and the sign-ups; for all sources or one. */
export function hookSources(funnel, source = '') {
    return hooksOf(funnel).map((hook, index) => {
        const sources = Object.entries(funnel.hookStats ?? {}).filter(([origin]) => !source || origin === source)
            .map(([origin, perHook]) => ({ id: origin, name: sourceName(funnel, origin), ...sumOfHook(funnel, perHook, hook.id, index) }))
            .filter(item => item.views > 0 || item.requests > 0).sort((a, b) => b.views - a.views);
        return { hook, sources, requests: sources.reduce((all, item) => all + item.requests, 0) };
    });
}

/** Views and sign-ups of one hook; numbers of removed hooks count for the first. */
function sumOfHook(funnel, perHook, id, index) {
    const known = new Set(hooksOf(funnel).map(hook => hook.id));
    const own = Object.entries(perHook).filter(([key]) => key === id || (index === 0 && !known.has(key)));
    const sum = name => own.reduce((all, [, counts]) => all + (counts[name] ?? 0), 0);
    return { views: sum('views'), requests: sum('requests') };
}

function sourceName(funnel, origin) {
    const way = funnel.transitions?.in?.find(item => item.id === origin);
    return nodeOf(funnel, origin)?.title ?? (way ? `aus „${way.name}“` : 'Direkt');
}

/** True once enough people saw a hook to judge its sign-up rate. */
export const enough = row => row.views >= SAMPLE;

/** The id of the hook with the best sign-up rate among those with enough data; "" while fewer than two have it or they tie. */
export function bestHook(rows) {
    const judged = rows.filter(enough).sort((a, b) => b.rate - a.rate);
    return judged.length > 1 && judged[0].rate > judged[1].rate ? judged[0].hook.id : '';
}
