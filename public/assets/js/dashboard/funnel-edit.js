/** Changes to a funnel in the browser: add, remove and connect steps, and the form the server reads. */
import { MAX_MAILS, nodeOf } from './funnel-rules.js';

const START = { source: { kind: 'link', target: '' }, mail: { day: 0, subject: '', body: '' }, goal: { url: '' } };
const TITLES = { source: 'Neue Quelle', goal: 'Angebot' };
const GAP = 160;

/** Which kinds of steps the funnel can still take. */
export function addable(funnel) {
    return {
        source: true,
        mail: funnel.nodes.filter(node => node.type === 'mail').length < MAX_MAILS,
        goal: !funnel.nodes.some(node => node.type === 'goal'),
    };
}

/** Add a step below the others; a source is wired to the opt-in page at once. Returns the new step. */
export function addNode(funnel, type, random = Math.random) {
    const lowest = Math.max(0, ...funnel.nodes.map(node => node.y));
    const node = { id: freshId(funnel, type, random), type, title: TITLES[type] ?? '', x: type === 'source' ? 40 : 1480, y: lowest + GAP, settings: { ...START[type] }, fixed: false };
    if (type === 'mail') node.settings.day = nextDay(funnel);
    funnel.nodes.push(retitle(node));
    const optin = funnel.nodes.find(other => other.type === 'optin');
    if (type === 'source' && optin) funnel.edges.push({ from: node.id, to: optin.id });
    return node;
}

/** Remove a step and its connections; fixed steps stay. */
export function removeNode(funnel, node) {
    if (node.fixed) return false;
    funnel.nodes = funnel.nodes.filter(other => other !== node);
    funnel.edges = funnel.edges.filter(edge => edge.from !== node.id && edge.to !== node.id);
    return true;
}

/** Whether the user may cut this connection; the wiring up to the thank-you page is fixed. */
export function cuttable(funnel, edge) {
    return ['thanks', 'mail'].includes(nodeOf(funnel, edge.from)?.type);
}

/** Change the name or one setting of a step. */
export function change(node, key, value) {
    if (key === 'title') node.title = value;
    else node.settings = { ...node.settings, [key]: key === 'day' ? day(value) : value };
    return retitle(node);
}

/** The funnel as the server reads it. */
export function serialize(funnel) {
    return {
        version: funnel.version,
        nodes: funnel.nodes.map(({ id, type, title, x, y, settings }) => ({ id, type, title, x, y, settings: settings ?? {} })),
        edges: funnel.edges.map(({ from, to }) => ({ from, to })),
    };
}

function retitle(node) {
    if (node.type === 'mail') node.title = `Tag ${node.settings.day ?? 0}: ${node.settings.subject || 'ohne Betreff'}`;
    return node;
}

function day(value) {
    return value === '' ? null : Math.max(0, Math.min(90, Math.round(Number(value)) || 0));
}

function nextDay(funnel) {
    const days = funnel.nodes.filter(node => node.type === 'mail').map(node => Number(node.settings?.day ?? 0));
    return days.length ? Math.min(90, Math.max(...days) + 2) : 0;
}

function freshId(funnel, type, random) {
    if (type === 'goal') return 'goal';
    if (type === 'source') return `s${Math.floor(random() * 0xffffffff).toString(16).padStart(8, '0')}`;
    let index = 0;
    while (nodeOf(funnel, `m${index}`)) index += 1;
    return `m${index}`;
}
