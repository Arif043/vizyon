/** The three groups below the stations as data: visitors, signing up and afterwards, each row with one short note. */
import { bookings, totals } from './funnel-flow.js';
import { number } from './funnel-dom.js';
import { automationOf } from './funnel-external.js';
import { hookSources, temperatureName } from './funnel-hooks.js';
import { handedOver, nodeOf, hasGoalButton, serviceName } from './funnel-model.js';
import { funnelName, targetId } from './funnel-targets.js';
import { series } from './funnel-stations.js';

const row = (key, icon, name, note = '') => ({ key, icon, name, note });

/** One row per hook: its heading, temperature and bridge page, and the sources that brought its visitors. */
export function hookRows(funnel, source = '') {
    return hookSources(funnel, source).map(({ hook, sources, requests }) => ({
        ...row('hooks', 'hook', hook.heading || hook.name),
        hook: hook.id,
        detail: `${temperatureName(hook.temperature)}${hook.bridge ? ' · über Brückenseite' : ''}`,
        note: sources.length ? sources.map(item => `${item.name} ${number(item.views)}`).join(' · ') : 'noch keine Besucher',
        extra: `${number(requests)} eingetragen`,
    }));
}

/** Address of the sign-up page and whether it is the built-in one. */
function page(funnel) {
    const settings = nodeOf(funnel, 'optin')?.settings ?? {};
    const chosen = (funnel.pageChoices ?? []).find(item => item.key === settings.page);
    if (chosen) return `${chosen.path} · aus „Inhalt“`;
    return settings.path ? `${settings.path} · eingebaut` : 'eingebaut';
}

function welcome(funnel, sum) {
    if (nodeOf(funnel, 'welcome')?.settings?.url) return `${number(sum.welcome ?? 0)} ${sum.welcome === 1 ? 'Klick' : 'Klicks'} aufs Angebot`;
    return funnel.application ? 'führt zur Bewerbung' : 'noch kein Angebot';
}

const button = funnel => (hasGoalButton(funnel) ? 'mit Button zum Ziel' : 'ohne Button');

function saleRows(funnel) {
    const product = id => funnel.sale.products.find(item => item.id === id)?.name;
    const extra = funnel.sale.bumpProduct ? ' · mit Zusatzangebot' : '';
    return [row('form', 'page', 'Verkaufsseite', page(funnel)),
        row('order', 'cart', 'Bestellung', product(funnel.sale.product) ? `${product(funnel.sale.product)}${extra}` : 'noch kein Produkt'),
        row('upsell', 'gift', 'Upsell', product(funnel.sale.upsellProduct) ?? 'aus'),
        row('downsell', 'gift', 'Downsell', product(funnel.sale.downsellProduct) ?? 'aus'),
        row('thanks', 'check', 'Dankeseite', 'nach dem Kauf')];
}

function signupRows(funnel, sum) {
    if (funnel.sale) return saleRows(funnel);
    const signup = name => row('signup', 'gift', name, welcome(funnel, sum));
    if (!funnel.application) {
        return [row('form', 'page', 'Formular-Seite', page(funnel)), signup('Angebot direkt danach'), row('thanks', 'check', 'Bestätigungs-Mail und Dankeseite', button(funnel))];
    }
    const questions = funnel.application.questions.length;
    return [row('form', 'page', 'Fallstudie', page(funnel)), signup('Nach dem Eintragen'), row('thanks', 'check', 'Dankeseite', button(funnel)),
        row('apply', 'list', 'Bewerbung (Fragen)', `${questions} ${questions === 1 ? 'Frage' : 'Fragen'}`),
        row('prepare', 'page', 'Vorbereitung', `${number(sum.prepare ?? 0)} Aufrufe`)];
}

function goalRow(funnel, source, sum) {
    if (funnel.sale) return row('orders', 'list', 'Bestellungen', `${number(sum.sale ?? 0)} bezahlt`);
    if (funnel.application) return row('call', 'talk', 'Gespräche und Bewerbungen', `${number(bookings(funnel, source))} gebucht`);
    const node = nodeOf(funnel, 'goal');
    const url = node?.settings?.url ?? '';
    const note = targetId(url) ? `Funnel „${funnelName(funnel, targetId(url))}“` : url;
    return row('goal', 'flag', node?.title ? `Ziel: ${node.title}` : 'Ziel', hasGoalButton(funnel) ? note : 'noch kein Ziel');
}

function followRow(funnel, source) {
    const mail = row('followup', 'mail', 'Follow-up');
    if (handedOver(funnel)) {
        const found = automationOf(funnel, nodeOf(funnel, 'reach')?.settings.automation);
        return { ...mail, note: `${serviceName(funnel)} · ${found?.name ?? 'keine Automation'}` };
    }
    const { count, finished } = series(funnel, source);
    if (!count) return { ...mail, note: 'noch keine E-Mail' };
    return { ...mail, note: `${count} ${count === 1 ? 'E-Mail' : 'E-Mails'} · ${number(finished)} ${finished === 1 ? 'hat' : 'haben'} alle erhalten` };
}

/** What follows the last e-mail of the series. */
function afterNote(funnel) {
    const plan = funnel.after ?? {};
    if (handedOver(funnel)) return `regelt ${serviceName(funnel)}`;
    if (plan.kind === 'broadcast') return 'laufende E-Mails';
    if (plan.kind !== 'funnel') return 'nichts weiter';
    const moved = (funnel.transitions?.out ?? []).filter(way => way.via.includes('after')).reduce((all, way) => all + (way.handovers ?? 0), 0);
    return `„${funnelName(funnel, plan.funnel)}“ · ${number(moved)} übergeben`;
}

/** The groups [{title, rows}] of a funnel, for all sources or one. */
export function groups(funnel, source = '') {
    const sum = totals(funnel, source);
    return [
        { title: '1 · Besucher holen', rows: hookRows(funnel, source) },
        { title: '2 · Eintragen', rows: signupRows(funnel, sum) },
        { title: '3 · Danach', rows: [goalRow(funnel, source, sum), followRow(funnel, source), row('after', 'next', 'Danach', afterNote(funnel))] },
    ];
}
