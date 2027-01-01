import { elementNode } from './element-core.js';

const languageNames = new Intl.DisplayNames(['de'], { type: 'language' });

/** Loads title, language and state of every download offer for the download field of posts and sections. */
export async function downloadChoices(basePath = '') {
    const response = await fetch(`${basePath}/api/v1/admin/downloads/choices`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error(`Downloads: ${response.status}`);
    return (await response.json()).data.offers;
}

/** Names an offer in the list: title, language and whether it is still a draft. */
export function choiceLabel(offer) {
    return `${offer.title} · ${languageNames.of(offer.locale)}${offer.newsletterOnly ? ' · Newsletter-Anmeldung' : ''}${offer.published ? '' : ' · Entwurf, auf der Website nicht sichtbar'}`;
}

/** Fills a select with "no download", every offer and a saved ID that no longer exists; the saved value stays selected. */
export function fillChoices(select, offers, value) {
    const options = [Object.assign(elementNode('option', 'Kein Download'), { value: '' }),
        ...offers.map(offer => Object.assign(elementNode('option', choiceLabel(offer)), { value: offer.id }))];
    if (value && !offers.some(offer => offer.id === value)) options.push(Object.assign(elementNode('option', 'Gelöschte oder unbekannte Datei'), { value }));
    select.replaceChildren(...options); select.value = value || '';
}
