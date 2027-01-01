/** The hash routes of the section "Funnels". */

const ID = '([a-f0-9]{32})';
const STEPS = 'sources|form|signup|thanks|goal|followup';
const ROUTES = [
    [/^#downloads\/new$/, () => ({ view: 'new' })],
    [/^#downloads\/new\/(file|newsletter)$/, kind => ({ view: 'form', mode: 'new', kind })],
    [/^#downloads\/newsletter$/, () => ({ view: 'form', mode: 'new', kind: 'newsletter' })],
    [/^#downloads\/free\/new$/, () => ({ view: 'form', mode: 'free', id: '' })],
    [new RegExp(`^#downloads/free/${ID}$`), id => ({ view: 'form', mode: 'free', id })],
    [/^#downloads\/contacts$/, () => ({ view: 'contacts', id: '' })],
    [new RegExp(`^#downloads/${ID}/contacts$`), id => ({ view: 'contacts', id })],
    [new RegExp(`^#downloads/${ID}/settings(?:/(offer|page|shipping))?$`), (id, section = 'offer') => ({ view: 'funnel', id, section, step: '' })],
    [new RegExp(`^#downloads/${ID}(?:/(${STEPS}))?$`), (id, step = '') => ({ view: 'funnel', id, section: '', step })],
];

/** Parses #downloads (list), #downloads/new[/file|/newsletter], /free/new|<id>, /contacts and /<id>[/<step>|/contacts|/settings[/<section>]]. */
export function downloadRoute(hash) {
    for (const [pattern, build] of ROUTES) {
        const match = pattern.exec(hash);
        if (match) return build(...match.slice(1));
    }
    return { view: 'list' };
}
