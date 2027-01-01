/** The hash routes of the section "Funnels". */

const ID = '([a-f0-9]{32})';
const STEPS = 'sources|hooks|form|signup|thanks|goal|followup|after|result|apply|prepare|call|order|upsell|downsell|orders';
const ROUTES = [
    [/^#funnels\/ladder$/, () => ({ view: 'ladder' })],
    [/^#funnels\/new$/, () => ({ view: 'new' })],
    [/^#funnels\/new\/(file|newsletter|application|sale)$/, kind => ({ view: 'form', mode: 'new', kind })],
    [/^#funnels\/newsletter$/, () => ({ view: 'form', mode: 'new', kind: 'newsletter' })],
    [/^#funnels\/free\/new$/, () => ({ view: 'form', mode: 'free', id: '' })],
    [new RegExp(`^#funnels/free/${ID}$`), id => ({ view: 'form', mode: 'free', id })],
    [/^#funnels\/contacts$/, () => ({ view: 'contacts', id: '' })],
    [new RegExp(`^#funnels/${ID}/contacts$`), id => ({ view: 'contacts', id })],
    [new RegExp(`^#funnels/${ID}/settings(?:/(offer|page|shipping|ladder))?$`), (id, section = 'offer') => ({ view: 'funnel', id, section, step: '' })],
    [new RegExp(`^#funnels/${ID}(?:/(${STEPS}))?$`), (id, step = '') => ({ view: 'funnel', id, section: '', step })],
];

/** Parses #funnels (list), #funnels/new[/file|/newsletter|/application|/sale], /free/new|<id>, /contacts and /<id>[/<step>|/contacts|/settings[/<section>]]. */
export function downloadRoute(hash) {
    for (const [pattern, build] of ROUTES) {
        const match = pattern.exec(hash);
        if (match) return build(...match.slice(1));
    }
    return { view: 'list' };
}
