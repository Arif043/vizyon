/** "Danach": what happens to a contact after the last follow-up e-mail. */
import { el, field } from './funnel-dom.js';
import { handedOver, mails, serviceName } from './funnel-model.js';
import { funnelOptions, wayLines } from './funnel-targets.js';

const EMPTY = { kind: '', funnel: '', tag: '' };

const set = (ctx, key, value, redraw = false) => ctx.edit(() => { ctx.funnel.after = { ...EMPTY, ...ctx.funnel.after, [key]: value }; }, redraw);

/** Builds the panel for one funnel draft. */
export function afterPanel(ctx) {
    const funnel = ctx.funnel;
    if (handedOver(funnel)) {
        return [el('p', 'general-hint', `${serviceName(funnel)} verschickt die Follow-ups und regelt selbst, was nach der letzten E-Mail passiert. Vizyon erfährt nicht, wann die Reihe zu Ende ist; baue den Anschluss in der Automation.`)];
    }
    const after = { ...EMPTY, ...funnel.after };
    const empty = mails(funnel).sent.length ? [] : [el('p', 'funnel-issue', 'Greift erst, wenn es im Follow-up eine Reihe gibt.')];
    const kind = field('funnel-after-kind', 'Nach der letzten E-Mail', {
        kind: 'select', value: after.kind, error: ctx.errors['after.kind'],
        choices: [['', 'Nichts weiter'], ['funnel', 'Nächster Funnel'], ['broadcast', 'Laufende E-Mails']],
        change: value => set(ctx, 'kind', value, true),
    });
    const part = { funnel: nextFunnel, broadcast }[after.kind];
    return [...empty, kind, ...(part ? part(ctx, after) : []), ...wayLines(funnel, 'out', ['after']).map(text => el('p', 'general-hint', text)),
        el('p', 'general-hint', 'Gilt für alle, die ab jetzt die letzte E-Mail bekommen. Wer gebucht hat und damit die Reihe beendet, bleibt hier.')];
}

function nextFunnel(ctx, after) {
    const choices = funnelOptions(ctx.funnel);
    if (!choices.length) return [el('p', 'funnel-issue', 'Es gibt noch keinen zweiten Funnel in dieser Sprache.')];
    return [field('funnel-after-funnel', 'Welcher Funnel?', {
        kind: 'select', value: after.funnel, error: ctx.errors['after.funnel'], choices: [['', 'Bitte wählen'], ...choices],
        change: value => set(ctx, 'funnel', value),
    }), el('p', 'general-hint', 'Der Kontakt bekommt dessen Follow-up ohne neues Formular und ohne neue Bestätigung, frühestens am nächsten Tag. Nur bestätigt und nicht abgemeldet, und jeden Funnel höchstens einmal.')];
}

function broadcast(ctx, after) {
    const service = ctx.funnel.newsletter?.service;
    const name = serviceName(ctx.funnel);
    let problem = '';
    if (!service?.configured) problem = `${name} ist noch nicht eingerichtet. Die Kontakte werden vorgemerkt und übertragen, sobald die Zugangsdaten eingetragen sind.`;
    else if (!service.tags) problem = `Für Tags fehlt die Profil-Angabe von ${name}: Bis dahin pausiert die Übertragung.`;
    return [field('funnel-after-tag', `Tag in ${name}`, {
        value: after.tag, error: ctx.errors['after.tag'], hint: 'Zum Beispiel „Newsletter“. Rundmails verschickst du im Dienst; Vizyon verschickt selbst keine.',
        change: value => set(ctx, 'tag', value),
    }), ...(problem ? [el('p', 'funnel-issue', problem)] : [])];
}
