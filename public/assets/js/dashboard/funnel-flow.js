/** Numbers of a funnel: how many people reached each step, and how many each connection lost. */
import { EXTERNAL, externalTotals } from './funnel-external.js';
import { nodeOf } from './funnel-rules.js';

const BENCHMARKS = { 'optin>confirm': 20, 'confirm>thanks': 60, 'thanks>goal': 10 };
const SAMPLE = 30;

/** People per step, for all sources or for one of them. */
export function totals(funnel, source = '') {
    const sum = {};
    for (const [origin, row] of Object.entries(funnel.stats ?? {})) {
        if (source && origin !== source) continue;
        for (const [id, count] of Object.entries(row)) sum[id] = (sum[id] ?? 0) + count;
    }
    return source ? sum : Object.assign(sum, externalTotals(funnel));
}

/** Volume, rate and loss of one connection; null for a connection that carries no people. */
export function edgeStat(funnel, sum, edge) {
    const from = nodeOf(funnel, edge.from);
    const to = nodeOf(funnel, edge.to);
    if (!from || !to || from.type === 'magnet') return null;
    if (EXTERNAL.has(to.type)) return reportedStat(sum, from, to);
    if (to.type === 'welcome') return branchStat(sum, to);
    const before = sum[from.id] ?? 0;
    if (from.type === 'source') return { count: before, rate: null, lost: 0, benchmark: null };
    const after = sum[to.id] ?? 0;
    const shared = funnel.edges.filter(other => other.to === to.id && nodeOf(funnel, other.from)?.type !== 'source').length > 1;
    const rate = before > 0 && !shared ? Math.round(after / before * 1000) / 10 : null;
    return { count: after, rate, lost: shared ? 0 : Math.max(0, before - after), benchmark: BENCHMARKS[`${from.type}>${to.type}`] ?? null, before };
}

/** A side step: clicks on the offer shown after signing up, as a share of those who signed up; nobody is lost there. */
function branchStat(sum, to) {
    const [before, count] = [sum.confirm ?? 0, sum[to.id] ?? 0];
    const rate = before > 0 ? Math.round(Math.min(count, before) / before * 1000) / 10 : null;
    return { count, rate, lost: 0, benchmark: null, before, branch: true };
}

/** Only e-mails of one automation compare with each other; period numbers and totals of the service never do. */
function reportedStat(sum, from, to) {
    if (to.type !== 'reachmail' || sum[from.id] === undefined || sum[to.id] === undefined) return null;
    const [before, after] = [sum[from.id], sum[to.id]];
    const rate = before > 0 && after <= before ? Math.round(after / before * 1000) / 10 : null;
    return { count: after, rate, lost: 0, benchmark: null, before, external: true };
}

/** Key of the first connection below its benchmark, once enough people passed it. */
export function bottleneck(funnel, sum) {
    for (const edge of ordered(funnel)) {
        const stat = edgeStat(funnel, sum, edge);
        if (stat?.benchmark && stat.rate !== null && stat.before >= SAMPLE && stat.rate < stat.benchmark) return edgeKey(edge);
    }
    return '';
}

/** Stable key of a connection. */
export function edgeKey(edge) {
    return `${edge.from}>${edge.to}`;
}

/** Steps in the order a visitor passes them. */
export function order(funnel) {
    const left = new Map(funnel.nodes.map(node => [node.id, funnel.edges.filter(edge => edge.to === node.id).length]));
    const queue = funnel.nodes.filter(node => left.get(node.id) === 0);
    const sorted = [];
    while (queue.length) {
        const node = queue.shift();
        sorted.push(node);
        for (const edge of funnel.edges.filter(item => item.from === node.id)) {
            left.set(edge.to, left.get(edge.to) - 1);
            if (left.get(edge.to) === 0) queue.push(nodeOf(funnel, edge.to));
        }
    }
    return sorted;
}

/** Shares of the sources among the people who reached one step. */
export function bySource(funnel, id) {
    return funnel.nodes.filter(node => node.type === 'source')
        .map(node => ({ id: node.id, title: node.title, count: funnel.stats?.[node.id]?.[id] ?? 0, visitors: funnel.stats?.[node.id]?.[node.id] ?? 0 }))
        .filter(row => row.visitors > 0);
}

function ordered(funnel) {
    const position = new Map(order(funnel).map((node, index) => [node.id, index]));
    return [...funnel.edges].sort((a, b) => position.get(a.from) - position.get(b.from));
}
