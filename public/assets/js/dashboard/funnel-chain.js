/** The funnel as a fixed vertical chain of step cards with the rate between them and the weakest step marked. */
import { el, link, number } from './funnel-dom.js';
import { automationOf } from './funnel-external.js';
import { bookings, bottleneck, totals, transition } from './funnel-flow.js';
import { hooksOf } from './funnel-hooks.js';
import { handedOver, mails, nodeOf, ofType, offersGoal, serviceName } from './funnel-model.js';

const REASONS = {
    'optin>confirm': ['form', rate => `Nur ${rate} % tragen sich ein`],
    'confirm>thanks': ['signup', rate => `Nur ${rate} % bestätigen ihre Adresse`],
    'thanks>goal': ['thanks', rate => `Nur ${rate} % klicken weiter zum Ziel`],
};
const BEFORE = { signup: 'optin>confirm', thanks: 'confirm>thanks', goal: 'thanks>goal' };

/** The steps of the chain as data: key, title, figure, lines, badge, transition from the step before and weakness. */
export function chainSteps(funnel, source = '') {
    const sum = totals(funnel, source);
    const weak = bottleneck(sum, offersGoal(funnel));
    return [sources(funnel, sum, source), form(funnel, sum), signup(funnel, sum), thanks(sum), goal(funnel, sum, source), follow(funnel, sum, source)]
        .map(step => {
            const pair = BEFORE[step.key];
            const linked = pair && (step.key !== 'goal' || offersGoal(funnel));
            const between = linked ? transition(sum, ...pair.split('>')) : null;
            const [key, reason] = REASONS[weak] ?? [];
            const warning = key === step.key ? `Engpass: ${reason(number(transition(sum, ...weak.split('>')).rate))} (Richtwert ${transition(sum, ...weak.split('>')).benchmark} %).` : '';
            return { ...step, between, weak: warning, weakBefore: pair === weak };
        });
}

const step = (key, title, figure, lines = [], badge = '') => ({ key, title, figure, lines, badge });

function sources(funnel, sum, source) {
    const rows = ofType(funnel, 'source').filter(node => !source || node.id === source)
        .map(node => `${node.title}: ${number(funnel.stats?.[node.id]?.[node.id] ?? 0)}`);
    return step('sources', 'Quellen', `${number(sum.optin ?? 0)} Besucher`, rows);
}

function form(funnel, sum) {
    const hooks = hooksOf(funnel).length;
    return step('form', 'Formular', `${number(sum.optin ?? 0)} Aufrufe`, hooks > 1 ? [`${hooks} Aufhänger`] : []);
}

function signup(funnel, sum) {
    const welcome = nodeOf(funnel, 'welcome')?.settings ?? {};
    const clicks = transition(sum, 'confirm', 'welcome');
    const line = welcome.url
        ? `${number(sum.welcome ?? 0)} Klicks auf das Angebot${clicks.rate === null ? '' : ` (${number(clicks.rate)} %)`}`
        : 'Noch kein Angebot nach dem Eintragen. Füge eines hinzu.';
    return step('signup', 'Nach dem Eintragen', `${number(sum.confirm ?? 0)} eingetragen`, [line]);
}

const thanks = sum => step('thanks', 'Dankeseite', `${number(sum.thanks ?? 0)} bestätigt`);

function goal(funnel, sum, source) {
    const node = nodeOf(funnel, 'goal');
    const title = node?.title ? `Ziel: ${node.title}` : 'Ziel';
    if (!offersGoal(funnel)) return step('goal', title, '–', ['Noch kein Ziel. Lege eines fest.']);
    return step('goal', title, `${number(sum.goal ?? 0)} weitergeklickt`, [`${number(bookings(funnel, source))} gebucht`]);
}

function follow(funnel, sum, source) {
    const links = ofType(funnel, 'link');
    const clicks = links.reduce((all, node) => all + (funnel.clicks?.[node.id] ?? 0), 0);
    const lines = handedOver(funnel) ? service(funnel, source) : own(funnel, sum);
    if (links.length) lines.push(`Links in E-Mail: ${links.length} · ${source ? 'Klicks nicht je Quelle' : `${number(clicks)} Klicks`}`);
    const count = handedOver(funnel) ? automationOf(funnel, nodeOf(funnel, 'reach')?.settings.automation)?.emails?.length ?? 0 : mails(funnel).sent.length;
    return step('followup', 'Follow-up', `${count} ${count === 1 ? 'E-Mail' : 'E-Mails'}`, lines, handedOver(funnel) ? serviceName(funnel) : 'Vizyon');
}

function own(funnel, sum) {
    const count = mails(funnel).sent.length;
    if (!count) return ['Noch keine E-Mail. Füge die erste hinzu.'];
    return [`${number(sum.m0 ?? 0)} haben die erste erhalten, ${number(sum[`m${count - 1}`] ?? 0)} die letzte`];
}

function service(funnel, source) {
    const found = automationOf(funnel, nodeOf(funnel, 'reach')?.settings.automation);
    if (!found) return ['Noch keine Automation gewählt.'];
    return [found.name, source ? 'Zahlen nicht je Quelle' : `${number(found.started ?? 0)} gestartet, ${number(found.completed ?? 0)} fertig (seit Beginn)`];
}

/** Draws the chain; every card opens its panel, the selected one is marked. */
export function renderChain(list, funnel, { source = '', selected = '' } = {}) {
    list.replaceChildren(...chainSteps(funnel, source).map((data, index) => item(funnel.id, data, index, selected)));
}

function item(id, data, index, selected) {
    const entry = el('li', 'funnel-link');
    if (index) entry.append(connector(data));
    const card = link('', `#downloads/${id}/${data.key}`, data.weak ? 'funnel-card funnel-card-weak' : 'funnel-card');
    if (data.key === selected) card.setAttribute('aria-current', 'true');
    const head = el('span', 'funnel-card-head');
    head.append(el('strong', '', data.title));
    if (data.badge) head.append(el('span', 'campaign-state', data.badge));
    card.append(head, el('span', 'funnel-card-figure', data.figure), ...data.lines.map(line => el('span', 'funnel-card-line', line)));
    if (data.weak) card.append(el('span', 'funnel-card-weakness', data.weak));
    entry.append(card);
    return entry;
}

function connector(data) {
    const stat = data.between;
    let text = '';
    if (data.key === 'followup') text = 'Start nach der Bestätigung';
    else if (stat && stat.rate !== null) text = `${number(stat.rate)} % gehen weiter, ${number(stat.lost)} springen ab`;
    return el('span', data.weakBefore ? 'funnel-connector funnel-connector-weak' : 'funnel-connector', text);
}
