/** Controls of the follow-up that pick, create or copy the reusable e-mails of the "E-Mails" area. */
import { button, el, field } from './funnel-dom.js';

/** The e-mail of a step, or null when none is chosen or it no longer exists. */
export const emailOf = (funnel, id) => (funnel.emails ?? []).find(email => email.id === id) ?? null;

/** Choices of all stored e-mails; `empty` is the text of the first, unset choice. */
export const emailChoices = (funnel, empty) => [['', empty], ...(funnel.emails ?? []).map(email => [email.id, email.name])];

/** Copies an e-mail and hands the id of the copy to `use`. */
export function duplicateButton(ctx, id, use) {
    const node = button('Duplizieren', 'button button-quiet', () => send(ctx, node, async () => {
        const answer = await ctx.api.request(`/api/v1/admin/emails/${id}/duplicate`, {});
        ctx.edit(() => { ctx.funnel.emails = answer.emails; use(answer.id); }, true);
    }));
    return node;
}

/** Adds a stored e-mail to the series, or creates a new one; `add(id)` appends it. */
export function addPart(ctx, full, add) {
    let chosen = '';
    const take = button('In die Reihe aufnehmen', 'button button-secondary', () => { if (chosen) add(chosen); });
    const pick = field('funnel-field-email-existing', 'Vorhandene E-Mail', {
        kind: 'select', choices: emailChoices(ctx.funnel, 'Bitte wählen'), change: value => { chosen = value; },
    });
    const box = el('details', 'funnel-details');
    box.append(el('summary', 'button button-secondary', 'Neue E-Mail anlegen'), ...newEmail(ctx, full, add));
    take.disabled = full;
    return [el('h4', '', 'E-Mail hinzufügen'), ...((ctx.funnel.emails ?? []).length ? [pick, take] : []), box];
}

function newEmail(ctx, full, add) {
    const values = { subject: '', body: '' };
    const subject = field('funnel-field-email-subject', 'Betreff', { change: value => { values.subject = value; } });
    const body = field('funnel-field-email-body', 'Text', {
        kind: 'long', hint: '{title} wird durch den Namen ersetzt, {link} durch den gemessenen Link der E-Mail.',
        change: value => { values.body = value; },
    });
    const error = el('p', 'field-error');
    error.setAttribute('role', 'alert');
    const create = button('Anlegen und aufnehmen', 'button button-secondary', () => send(ctx, create, async () => {
        const answer = await ctx.api.request('/api/v1/admin/emails', { name: '', link: '', ...values });
        ctx.funnel.emails = answer.emails;
        add(answer.id);
    }, error));
    create.disabled = full;
    return [subject, body, error, create];
}

/** Runs one request of a button; a failure is shown beside it and the button works again. */
async function send(ctx, node, action, error = null) {
    node.disabled = true;
    if (error) error.textContent = '';
    try {
        await action();
    } catch (failure) {
        node.disabled = false;
        const text = Object.values(failure.fields ?? {}).join(' ') || failure.message;
        if (error) error.textContent = text;
        else node.after(Object.assign(el('p', 'field-error', `${text} Bitte erneut versuchen.`), { role: 'alert' }));
    }
}
