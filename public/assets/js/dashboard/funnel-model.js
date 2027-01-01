/** The funnel as the server sends it (steps and connections), read and changed as the fixed chain the page shows. */

/** Most follow-up e-mails, tracked links and sources of one funnel. */
export const MAX_MAILS = 10;
export const MAX_LINKS = 20;
export const MAX_SOURCES = 12;

/** Step of a funnel by its id, or null. */
export const nodeOf = (funnel, id) => funnel.nodes.find(node => node.id === id) ?? null;

/** All steps of one type. */
export const ofType = (funnel, type) => funnel.nodes.filter(node => node.type === type);

/** True when the newsletter service sends the follow-ups of this funnel. */
export const handedOver = funnel => funnel.followUp?.sender === 'newsletter';

/** The provider's display name, as the server names it. */
export const serviceName = funnel => funnel.newsletter?.service?.name ?? 'Newsletter-Dienst';

/** Whether the thank-you page leads to the goal. */
export const hasGoalButton = funnel => funnel.edges.some(edge => edge.from === 'thanks' && edge.to === 'goal');

/** The e-mails that are sent, in the order of the chain, and the unused drafts, both as settings. */
export function mails(funnel) {
    const sent = [];
    let from = 'thanks';
    for (let step = 0; step <= MAX_MAILS; step += 1) {
        const next = funnel.edges.find(edge => edge.from === from && nodeOf(funnel, edge.to)?.type === 'mail');
        if (!next || sent.includes(next.to)) break;
        sent.push(next.to);
        from = next.to;
    }
    const settings = id => ({ day: 0, email: '', ...nodeOf(funnel, id).settings });
    return { sent: sent.map(settings), drafts: ofType(funnel, 'mail').filter(node => !sent.includes(node.id)).map(node => settings(node.id)) };
}

/** Replaces the e-mail steps: the sent ones form the chain behind the thank-you page, drafts stay unconnected. */
export function putMails(funnel, sent, drafts) {
    const kept = new Set(funnel.nodes.filter(node => node.type !== 'mail').map(node => node.id));
    funnel.nodes = funnel.nodes.filter(node => node.type !== 'mail');
    funnel.edges = funnel.edges.filter(edge => kept.has(edge.from) && kept.has(edge.to));
    [...sent, ...drafts].forEach((settings, index) => funnel.nodes.push(step(`m${index}`, 'mail', '', settings)));
    sent.forEach((_, index) => funnel.edges.push({ from: index ? `m${index - 1}` : 'thanks', to: `m${index}` }));
}

/** The day a new e-mail at the end of the series gets. */
export const nextDay = sent => (sent.length ? Math.min(90, Number(sent.at(-1).day || 0) + 2) : 0);

/** Moves the e-mail one place; the days of the series stay where they are, so they remain ascending. */
export function moveMail(sent, index, by) {
    const other = index + by;
    if (!sent[index] || !sent[other]) return sent;
    const copy = sent.map(mail => ({ ...mail }));
    [copy[index].email, copy[other].email] = [sent[other].email, sent[index].email];
    return copy;
}

/** Adds a source that is counted on its own. */
export function addSource(funnel, random = Math.random) {
    const node = step(`s${hex(random)}`, 'source', 'Neue Quelle', { kind: 'link', target: '' });
    funnel.nodes.push(node);
    funnel.edges.push({ from: node.id, to: 'optin' });
    return node;
}

/** Adds a tracked link for e-mails; the server gives it its final id. */
export function addLink(funnel, random = Math.random) {
    const node = step(`l${hex(random)}`, 'link', 'Neuer Link', { target: '', url: '' });
    funnel.nodes.push(node);
    return node;
}

/** Removes a source or link with its connections. */
export function removeStep(funnel, id) {
    funnel.nodes = funnel.nodes.filter(node => node.id !== id);
    funnel.edges = funnel.edges.filter(edge => edge.from !== id && edge.to !== id);
}

/** Stores name or address of the goal; the step disappears when both are empty. */
export function setGoal(funnel, key, value) {
    const goal = nodeOf(funnel, 'goal') ?? funnel.nodes[funnel.nodes.push(step('goal', 'goal', '', { url: '' })) - 1];
    if (key === 'title') goal.title = value;
    else goal.settings = { ...goal.settings, url: value };
    if (!goal.title && !goal.settings.url) removeStep(funnel, 'goal');
    syncGoal(funnel);
}

/** Switches the goal on once it has an address and the thank-you page has heading and button; off without an address. */
export function syncGoal(funnel) {
    const url = String(nodeOf(funnel, 'goal')?.settings?.url ?? '').trim();
    const thanks = nodeOf(funnel, 'thanks')?.settings ?? {};
    const linked = hasGoalButton(funnel);
    if (url === '') funnel.edges = funnel.edges.filter(edge => !(edge.from === 'thanks' && edge.to === 'goal'));
    else if (!linked && thanks.heading?.trim() && thanks.label?.trim()) funnel.edges.push({ from: 'thanks', to: 'goal' });
}

/** Chooses the automation of the newsletter service; without one the step is gone. */
export function setAutomation(funnel, automation) {
    funnel.nodes = funnel.nodes.filter(node => node.type !== 'reach' && node.type !== 'reachmail');
    funnel.edges = funnel.edges.filter(edge => nodeOf(funnel, edge.from) && nodeOf(funnel, edge.to));
    if (automation) funnel.nodes.push(step('reach', 'reach', '', { automation }));
}

/** The funnel as the server reads it; the e-mails of an automation come from the service and are not sent back. */
export function serialize(funnel) {
    const nodes = funnel.nodes.filter(node => node.type !== 'reachmail');
    const known = new Set(nodes.map(node => node.id));
    return {
        version: funnel.version,
        nodes: nodes.map(({ id, type, title, x = 0, y = 0, settings }) => ({ id, type, title, x, y, settings: settings ?? {} })),
        edges: funnel.edges.filter(edge => known.has(edge.from) && known.has(edge.to)).map(({ from, to }) => ({ from, to })),
        ...(funnel.application ? { application: applicationSettings(funnel.application) } : {}),
        ...(funnel.sale ? { sale: saleSettings(funnel.sale) } : {}),
        ...(funnel.ladder ? { ladder: funnel.ladder } : {}),
        ...(funnel.after ? { after: funnel.after } : {}),
        ...(funnel.followUp ? { followUp: { sender: funnel.followUp.sender, tags: funnel.followUp.tags } } : {}),
    };
}

/** The application settings without what only the server reports. */
const applicationSettings = ({ won, services, appointments, ...settings }) => settings;
const saleSettings = ({ products, files, payment, ...settings }) => settings;

const step = (id, type, title, settings) => ({ id, type, title, x: 0, y: 0, settings: { ...settings }, fixed: false });

const hex = random => Math.floor(random() * 0xffffffff).toString(16).padStart(8, '0');
