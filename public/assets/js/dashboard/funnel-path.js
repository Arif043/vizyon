/** The funnel as a path of Bausteine in their fixed order, each with its state in one sentence and its number of people. */
import { bookings, totals } from './funnel-flow.js';
import { hooksOf } from './funnel-hooks.js';
import { issues } from './funnel-issues.js';
import { mails, nodeOf } from './funnel-model.js';
import { series, stations } from './funnel-stations.js';
import { funnelName, targetId } from './funnel-targets.js';

export const NAMES = { hooks: 'Aufhänger', bridge: 'Brückenseite', optin: 'Formularseite', sales: 'Verkaufsseite', welcome: 'Angebot direkt danach',
    upsell: 'Upsell', downsell: 'Downsell', confirm: 'Bestätigung', apply: 'Bewerbung', followup: 'Follow-up', goal: 'Ziel' };
/** Bausteine that are a page of the website. */
export const PAGE_ROLE = { bridge: 'bridge', optin: 'optin', sales: 'sales', upsell: 'upsell', downsell: 'downsell', confirm: 'thanks', apply: 'apply' };
/** Optional Bausteine and the one each follows. */
const OPTIONAL = { bridge: 'hooks', welcome: 'optin', upsell: 'sales', downsell: 'upsell' };

const order = funnel => ['hooks', 'bridge', ...(funnel.sale ? ['sales', 'upsell', 'downsell'] : ['optin', 'welcome']), 'confirm', ...(funnel.application ? ['apply'] : []), 'followup', 'goal'];

const pageOf = (funnel, key) => funnel.pages.find(page => page.role === PAGE_ROLE[key]);

const hasWelcome = funnel => Object.values(nodeOf(funnel, 'welcome')?.settings ?? {}).some(value => typeof value === 'string' && value.trim() !== '');

function present(funnel, key, added) {
    if (key === 'welcome') return added === 'welcome' || hasWelcome(funnel);
    if (['bridge', 'upsell', 'downsell'].includes(key)) return Boolean(pageOf(funnel, key));
    return true;
}

/** The optional Baustein that may be added behind `after`, or "". */
export function addable(funnel, after, added = '') {
    const found = Object.keys(OPTIONAL).find(key => OPTIONAL[key] === after && order(funnel).includes(key) && !present(funnel, key, added));
    if (found === 'downsell' && !pageOf(funnel, 'upsell')) return '';
    if (!found && after === 'sales' && pageOf(funnel, 'upsell') && !pageOf(funnel, 'downsell')) return '';
    return found ?? '';
}

export const isOptional = key => key in OPTIONAL;

const count = (amount, one, many) => `${amount} ${amount === 1 ? one : many}`;

function goalState(funnel) {
    const url = nodeOf(funnel, 'goal')?.settings?.url ?? '';
    if (targetId(url)) return `Weiter zu „${funnelName(funnel, targetId(url))}“`;
    return url || (funnel.application ? `${bookings(funnel)} gebucht` : 'Noch kein Ziel');
}

function followState(funnel) {
    const sent = mails(funnel).sent.length;
    if (funnel.followUp?.sender === 'newsletter') return 'Der Newsletter-Dienst verschickt';
    return sent ? count(sent, 'E-Mail', 'E-Mails') : 'Noch keine E-Mail';
}

function plainState(funnel, key) {
    const page = pageOf(funnel, key);
    if (page) return page.path || 'Adresse fehlt';
    if (key === 'hooks') return count(hooksOf(funnel).length, 'Aufhänger', 'Aufhänger');
    if (key === 'welcome') return nodeOf(funnel, 'welcome')?.settings?.heading || 'Noch leer';
    if (key === 'followup') return followState(funnel);
    return key === 'goal' ? goalState(funnel) : 'Noch nicht angelegt';
}

/** The Baustein a problem of funnel-issues.js belongs to. */
function owner(funnel, step) {
    const map = { hooks: 'hooks', sources: 'hooks', form: funnel.sale ? 'sales' : 'optin', order: 'sales', signup: 'welcome', thanks: 'confirm',
        apply: 'apply', prepare: 'apply', upsell: 'upsell', downsell: 'downsell', followup: 'followup', shipping: 'followup', goal: 'goal', after: 'goal', ladder: 'goal' };
    return map[step] ?? '';
}

/** [state sentence, whether it is a warning]. */
function state(funnel, key, problems) {
    const missing = pageOf(funnel, key)?.missing ?? [];
    if (missing.length) return [missing.join(', '), true];
    const problem = problems.find(item => owner(funnel, item.step) === key);
    return problem ? [problem.text, true] : [plainState(funnel, key), false];
}

function figure(funnel, key, found, source) {
    const names = { hooks: 'visitors', optin: 'confirm', sales: 'order', confirm: funnel.sale ? 'sale' : 'thanks', apply: 'applied',
        upsell: 'upsell', downsell: 'downsell', goal: funnel.application ? 'won' : 'goal' };
    const station = found.find(item => item.key === names[key]);
    if (station) return station.count === null ? null : { ...station, label: station.unit === 'gebucht' ? 'gebucht' : station.label };
    if (key === 'welcome') return { label: 'Klicks', count: totals(funnel, source).welcome ?? 0, rate: null };
    if (key === 'followup') return { label: 'haben alle erhalten', count: series(funnel, source).finished, rate: null };
    return null;
}

/** [{key, name, text, warning, figure, optional}] of a funnel; `added` keeps a just added empty Baustein visible. */
export function bausteine(funnel, { source = '', added = '' } = {}) {
    const found = stations(funnel, source);
    const problems = issues(funnel);
    return order(funnel).filter(key => present(funnel, key, added)).map(key => {
        const [text, warning] = state(funnel, key, problems);
        const name = key === 'optin' && funnel.application ? 'Fallstudie mit Formular' : NAMES[key];
        return { key, name, text, warning, figure: figure(funnel, key, found, source), optional: isOptional(key) };
    });
}
