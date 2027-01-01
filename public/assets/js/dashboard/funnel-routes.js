/** The hash routes of the section "Funnels". */

const ID = '([a-f0-9]{32})';
const STEPS = 'hooks|bridge|optin|sales|welcome|upsell|downsell|confirm|apply|followup|goal';
const ROUTES = [
    [/^#funnels\/ladder$/, () => ({ view: 'ladder' })],
    [/^#funnels\/new$/, () => ({ view: 'new' })],
    [/^#funnels\/new\/(file|newsletter|application|sale)$/, kind => ({ view: 'new', kind })],
    [/^#funnels\/free\/new$/, () => ({ view: 'form', mode: 'free', id: '' })],
    [new RegExp(`^#funnels/free/${ID}$`), id => ({ view: 'form', mode: 'free', id })],
    [/^#funnels\/contacts$/, () => ({ view: 'contacts', id: '' })],
    [new RegExp(`^#funnels/${ID}/contacts$`), id => ({ view: 'contacts', id })],
    [new RegExp(`^#funnels/${ID}(?:/(${STEPS}))?$`), (id, step = '') => ({ view: 'funnel', id, step })],
];

/** Parses #funnels (list), #funnels/new[/file|/newsletter|/application|/sale], /free/new|<id>, /contacts and /<id>[/<Baustein>|/contacts]. */
export function funnelRoute(hash) {
    for (const [pattern, build] of ROUTES) {
        const match = pattern.exec(hash);
        if (match) return build(...match.slice(1));
    }
    return { view: 'list' };
}
