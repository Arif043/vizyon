/** Panel of the follow-up: Vizyon's series with drafts, or the automation of the newsletter service, and the links. */
import { button, el, field, number } from './funnel-dom.js';
import { totals, transition } from './funnel-flow.js';
import { handedOver, mails, MAX_MAILS, moveMail, nextDay, putMails } from './funnel-model.js';
import { linksPart } from './funnel-panel-links.js';
import { servicePart } from './funnel-panel-service.js';

/** The follow-up e-mails of the sender and the tracked links. */
export function followUpPanel(ctx) {
    const part = handedOver(ctx.funnel) ? servicePart(ctx) : series(ctx);
    return [...part, ...linksPart(ctx)];
}

function series(ctx) {
    const { sent, drafts } = mails(ctx.funnel);
    const write = (list, rest = drafts, redraw = true) => ctx.edit(() => putMails(ctx.funnel, list, rest), redraw);
    const list = el('ol', 'funnel-items');
    list.append(...sent.map((mail, index) => item(ctx, sent, drafts, index, write)));
    const add = button('E-Mail hinzufügen', 'button button-secondary', () => write([...sent, { day: nextDay(sent), subject: '', body: '' }]));
    add.disabled = sent.length + drafts.length >= MAX_MAILS;
    return [el('p', 'general-hint', 'Vizyon sendet die E-Mails in dieser Reihenfolge an Kontakte mit Newsletter-Einwilligung. {title} wird durch den Namen ersetzt.'),
        ...(sent.length ? [list] : [el('p', 'cms-notice', 'Noch keine E-Mail in der Reihe.')]), add, ...draftPart(sent, drafts, write)];
}

function item(ctx, sent, drafts, index, write) {
    const mail = sent[index];
    const entry = el('li', 'funnel-item');
    const errors = key => ctx.errors[`m${index}.${key}`];
    const box = el('details', 'funnel-details');
    box.open = !mail.subject || ['day', 'subject', 'body'].some(errors);
    box.append(el('summary', '', `Tag ${mail.day}: ${mail.subject || 'ohne Betreff'}`));
    const change = (key, value) => {
        mail[key] = key === 'day' && value !== '' ? Math.max(0, Math.min(90, Math.round(Number(value)) || 0)) : value;
        write(sent, drafts, false);
    };
    for (const [key, label, kind] of [['day', 'Tage nach der Bestätigung', 'number'], ['subject', 'Betreff', 'text'], ['body', 'Text', 'long']]) {
        box.append(field(`funnel-field-m${index}-${key}`, label, { kind, value: mail[key], error: errors(key), change: value => change(key, value) }));
    }
    box.append(actions(sent, index, write));
    entry.append(el('p', 'general-hint', numbers(ctx, index)), box);
    return entry;
}

function numbers(ctx, index) {
    const sum = totals(ctx.funnel, ctx.source);
    const got = `${number(sum[`m${index}`] ?? 0)} erhalten`;
    if (!index) return got;
    const stat = transition(sum, `m${index - 1}`, `m${index}`);
    return stat.rate === null ? got : `${got} · ${number(Math.round((100 - stat.rate) * 10) / 10)} % weniger als bei der E-Mail davor`;
}

function actions(sent, index, write) {
    const row = el('div', 'funnel-actions');
    const move = (text, by) => {
        const node = button(text, 'button button-quiet', () => write(moveMail(sent, index, by)));
        node.disabled = !sent[index + by];
        node.setAttribute('aria-label', `E-Mail ${index + 1} ${text.toLowerCase()} schieben`);
        return node;
    };
    row.append(move('Nach oben', -1), move('Nach unten', 1),
        button('Entfernen', 'button button-secondary', () => write(sent.filter((_, other) => other !== index))));
    return row;
}

function draftPart(sent, drafts, write) {
    if (!drafts.length) return [];
    const list = el('ul', 'funnel-items');
    list.append(...drafts.map((mail, index) => {
        const entry = el('li', 'funnel-item');
        const rest = drafts.filter((_, other) => other !== index);
        const adopt = button('In die Reihe aufnehmen', 'button button-quiet', () => write([...sent, { ...mail, day: Math.max(nextDay(sent), Number(mail.day) || 0) }], rest));
        adopt.disabled = sent.length >= MAX_MAILS;
        const row = el('div', 'funnel-actions');
        row.append(adopt, button('Entwurf löschen', 'button button-secondary', () => write(sent, rest)));
        entry.append(el('strong', '', mail.subject || 'Neue E-Mail'), row);
        return entry;
    }));
    return [el('h4', '', 'Entwürfe'), el('p', 'general-hint', 'Entwürfe werden nicht gesendet.'), list];
}
