import { elementNode } from './element-core.js';

const languageNames = new Intl.DisplayNames(['de'], { type: 'language' });

/** Loads title, language and state of every funnel for the download field of posts and sections. */
export async function loadFunnelChoices(basePath = '') {
    const response = await fetch(`${basePath}/api/v1/admin/funnels/choices`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error(`Funnels: ${response.status}`);
    return (await response.json()).data.funnels;
}

/** Names a funnel in the list: title, language and whether it is still a draft. */
export function choiceLabel(funnel) {
    return `${funnel.title} · ${languageNames.of(funnel.locale)}${funnel.newsletterOnly ? ' · Newsletter-Anmeldung' : ''}${funnel.published ? '' : ' · Entwurf, auf der Website nicht sichtbar'}`;
}

/** A funnel as options [value, label]: the funnel itself (standard hook) and, with several hooks, each further hook. */
export function funnelChoices(funnel) {
    const label = choiceLabel(funnel);
    return [[funnel.id, label], ...(funnel.hooks ?? []).slice(1).map(hook => [`${funnel.id}:${hook.id}`, `${label} · Aufhänger „${hook.name}“`])];
}

/** Fills a select with "no download", every funnel and a saved ID that no longer exists; the saved value stays selected. */
export function fillChoices(select, funnels, value) {
    const options = [Object.assign(elementNode('option', 'Kein Download'), { value: '' }),
        ...funnels.flatMap(funnelChoices).map(([id, label]) => Object.assign(elementNode('option', label), { value: id }))];
    if (value && !funnels.flatMap(funnelChoices).some(([id]) => id === value)) options.push(Object.assign(elementNode('option', 'Gelöschte oder unbekannte Datei'), { value }));
    select.replaceChildren(...options); select.value = value || '';
}
