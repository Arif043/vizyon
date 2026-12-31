/** Steps measured outside the funnel counters: tracked links in e-mails and the automation of the newsletter service. */

/** Step types that have no numbers per source. */
export const EXTERNAL = new Set(['link', 'reach', 'reachmail']);

const REPORTED = new Set(['reach', 'reachmail']);

/** The fetched report behind an automation step or one of its e-mails, or null. */
export function report(funnel, node) {
    const list = node.type === 'reach' ? funnel.newsletter?.automations : funnel.newsletter?.mails;
    const id = node.type === 'reach' ? node.settings?.automation : node.settings?.mail;
    return REPORTED.has(node.type) ? list?.find(item => item.id === id) ?? null : null;
}

/** Numbers per link and automation step: clicks of the period, started contacts, sent e-mails. */
export function externalTotals(funnel) {
    const sum = {};
    for (const node of funnel.nodes) {
        const found = report(funnel, node);
        if (node.type === 'link') sum[node.id] = funnel.clicks?.[node.id] ?? 0;
        else if (found) sum[node.id] = node.type === 'reach' ? found.started : found.sent;
    }
    return sum;
}

/** The largest number of comparable steps: totals of the newsletter service never dwarf those of the period. */
export function scale(funnel, totals, type) {
    const group = REPORTED.has(type);
    return Math.max(1, ...funnel.nodes.filter(node => REPORTED.has(node.type) === group).map(node => totals[node.id] ?? 0));
}

/** The second line of an automation step or e-mail. */
export function details(funnel, node) {
    const found = report(funnel, node);
    if (!found) return '';
    const parts = node.type === 'reach' ? [['inProgress', 'in Arbeit'], ['completed', 'fertig'], ['failed', 'fehlgeschlagen']]
        : [['opened', 'geöffnet'], ['clicked', 'geklickt'], ['unsubscribed', 'abgemeldet']];
    return parts.map(([key, label]) => `${(found[key] ?? 0).toLocaleString('de-DE')} ${label}`).join(' · ');
}

/** Why an external step shows no number, or "" when it has one. */
export function missing(funnel, node, view) {
    if (!EXTERNAL.has(node.type)) return '';
    if (view.source) return 'nicht je Quelle';
    return REPORTED.has(node.type) && !report(funnel, node) ? 'noch keine Zahlen' : '';
}

/** Draw the connections of external steps anew; the user never wires them. */
export function wire(funnel) {
    // Also drops the connections of e-mail steps that are gone already.
    const kept = new Set(funnel.nodes.filter(node => !EXTERNAL.has(node.type)).map(node => node.id));
    funnel.edges = funnel.edges.filter(edge => kept.has(edge.from) && kept.has(edge.to));
    const reach = funnel.nodes.find(node => node.type === 'reach');
    const connect = (from, to) => funnel.edges.push({ from, to });
    if (reach) connect('thanks', reach.id);
    funnel.nodes.filter(node => node.type === 'reachmail').forEach((node, index) => connect(index ? `r${index - 1}` : 'reach', node.id));
    for (const node of funnel.nodes) if (node.type === 'link') connect(reach ? 'reach' : 'thanks', node.id);
}

/** Rebuild the e-mail steps from the assignment of the automation step; an e-mail keeps its place. */
export function syncReach(funnel) {
    const reach = funnel.nodes.find(node => node.type === 'reach');
    const before = funnel.nodes.filter(node => node.type === 'reachmail');
    funnel.nodes = funnel.nodes.filter(node => node.type !== 'reachmail');
    if (reach) {
        reach.title = report(funnel, reach)?.name ?? 'Automation wählen';
        (reach.settings.mails ?? []).forEach((mail, index) => {
            const old = before.find(node => node.settings.mail === mail);
            const node = { id: `r${index}`, type: 'reachmail', title: '', x: old?.x ?? reach.x + 360 * (index + 1), y: old?.y ?? reach.y, settings: { mail }, fixed: true };
            node.title = report(funnel, node)?.subject ?? 'E-Mail nicht im letzten Abruf';
            funnel.nodes.push(node);
        });
    }
    wire(funnel);
}

/** The id a selected link has after saving: the server names new links, their place stays. */
export function reselect(node, saved) {
    if (node?.type !== 'link') return node?.id ?? '';
    return saved.nodes.find(other => other.type === 'link' && other.x === node.x && other.y === node.y)?.id ?? '';
}
