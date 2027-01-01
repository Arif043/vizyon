/** Step types of a funnel, which steps may follow each other, and what a funnel still lacks. */
import { report } from './funnel-external.js';
import { followUpIssues, handedOver } from './funnel-followup.js';

export const TYPES = {
    source: { label: 'Quelle', count: 'Besucher' },
    magnet: { label: 'Lead-Magnet', count: '' },
    optin: { label: 'Eintragungsseite', count: 'Aufrufe' },
    welcome: { label: 'Nach dem Eintragen', count: 'Klicks' },
    confirm: { label: 'Bestätigungs-E-Mail', count: 'eingetragen' },
    thanks: { label: 'Dankeseite mit Angebot', count: 'bestätigt' },
    mail: { label: 'Follow-up-E-Mail', count: 'erhalten' },
    goal: { label: 'Ziel', count: 'weitergeklickt' },
    reach: { label: 'Reach-Automation', count: 'gestartet' },
    reachmail: { label: 'E-Mail aus Reach', count: 'gesendet' },
    link: { label: 'Link in E-Mail', count: 'Klicks' },
};

/** The most follow-up e-mails one funnel may hold. */
export const MAX_MAILS = 10;

const ALLOWED = { source: ['optin'], magnet: ['optin'], optin: ['confirm', 'welcome'], welcome: [], confirm: ['thanks'], thanks: ['goal', 'mail'], mail: ['mail'], goal: [], reach: [], reachmail: [], link: [] };
const OPEN = new Set(['thanks', 'mail']);

/** The kind of a step; e-mails of Vizyon are unused drafts while the newsletter service sends. */
export const typeLabel = (funnel, node) => (draft(funnel, node) ? `${TYPES[node.type].label} · Entwurf` : TYPES[node.type].label);

/** True for an e-mail that is not sent because the newsletter service sends the follow-ups. */
export const draft = (funnel, node) => node.type === 'mail' && handedOver(funnel);

/** Step of a funnel by its id. */
export function nodeOf(funnel, id) {
    return funnel.nodes.find(node => node.id === id) ?? null;
}

/** Whether the user may connect this step onward; the first steps of a funnel are wired by Vizyon. */
export function connects(node) {
    return OPEN.has(node.type);
}

/** Whether a connection from one step to another makes sense. */
export function canConnect(funnel, from, to) {
    if (!from || !to || from.id === to.id || !ALLOWED[from.type].includes(to.type)) return false;
    if (funnel.edges.some(edge => edge.from === from.id && nodeOf(funnel, edge.to)?.type === to.type)) return false;
    if (['mail', 'goal'].includes(to.type) && funnel.edges.some(edge => edge.to === to.id)) return false;
    return !reaches(funnel, to.id, from.id);
}

/** Steps this one could be connected to right now. */
export function targets(funnel, node) {
    return connects(node) ? funnel.nodes.filter(other => canConnect(funnel, node, other)) : [];
}

/** What is missing, per step and in total; `errors` are the server's messages keyed "<step>.<field>". */
export function issues(funnel, errors = {}) {
    const byNode = {};
    for (const node of funnel.nodes) {
        const found = [...CHECKS[node.type](funnel, node), ...rejected(errors, node)];
        if (found.length) byNode[node.id] = found;
    }
    const global = [...(errors.graph ? [errors.graph] : []), ...followUpIssues(funnel, errors)];
    return { byNode, global, total: global.length + Object.values(byNode).flat().length };
}

const leads = (funnel, id, type) => funnel.edges.some(edge => edge.from === id && nodeOf(funnel, edge.to)?.type === type);
const loose = (funnel, node, text) => (funnel.edges.some(edge => edge.to === node.id) ? [] : [text]);
const blank = (node, key, text) => (String(node.settings?.[key] ?? '').trim() === '' ? [text] : []);
const rejected = (errors, node) => Object.entries(errors).filter(([key]) => key.startsWith(`${node.id}.`)).map(([, text]) => text);

const gone = (funnel, node, text) => (funnel.newsletter?.fetchedAt && !report(funnel, node) ? [text] : []);

const automation = (funnel, node) => (node.settings?.automation ? gone(funnel, node, 'Die Automation steht nicht mehr im letzten Abruf.') : ['Noch keine Automation gewählt.']);

const CHECKS = {
    link: (funnel, node) => blank(node, 'target', 'Ziel fehlt.'),
    reach: automation,
    reachmail: (funnel, node) => gone(funnel, node, 'Nicht mehr im letzten Abruf.'),
    source: (funnel, node) => (node.settings?.kind === 'other' ? [] : blank(node, 'target', 'Ohne Angabe lässt sich diese Quelle nicht zählen.')),
    magnet: () => [],
    optin: () => [],
    welcome: () => [],
    confirm: () => [],
    thanks: (funnel, node) => (leads(funnel, node.id, 'goal') ? [] : ['Kein Angebot: Die Seite führt zu keinem Ziel.']),
    mail: (funnel, node) => [...loose(funnel, node, 'Nicht verbunden: Diese E-Mail wird nicht gesendet.'), ...blank(node, 'subject', 'Betreff fehlt.')],
    goal: (funnel, node) => [...loose(funnel, node, 'Nicht verbunden: Die Dankeseite zeigt dieses Angebot nicht.'), ...blank(node, 'url', 'Adresse fehlt.')],
};

function reaches(funnel, from, target, seen = new Set()) {
    if (from === target) return true;
    if (seen.has(from)) return false;
    seen.add(from);
    return funnel.edges.some(edge => edge.from === from && reaches(funnel, edge.to, target, seen));
}
