/** Panels of the visitor pages: sign-up form, page after signing up, thank-you page and goal. */
import { el, field } from './funnel-dom.js';
import { hooksPart } from './funnel-panel-hooks.js';
import { nodeOf, setGoal, syncGoal } from './funnel-model.js';

/** A field bound to one setting of a step; typing changes the draft without redrawing the panel. */
export function setting(ctx, id, key, label, kind = 'text', hint = '') {
    const node = nodeOf(ctx.funnel, id);
    return field(`funnel-field-${id}-${key}`, label, {
        kind, hint, value: node.settings?.[key], error: ctx.errors[`${id}.${key}`],
        change: value => ctx.edit(() => {
            node.settings = { ...node.settings, [key]: value };
            if (id === 'thanks') syncGoal(ctx.funnel);
        }),
    });
}

/** The read-only address of the opt-in page and its hooks. */
export function formPanel(ctx) {
    const path = nodeOf(ctx.funnel, 'optin').settings.path;
    const address = path ? `Eigene Seite: ${path}` : 'Noch keine eigene Seite. Die Texte gelten nur für sie; Pfad anlegen unter Einstellungen, „Formular und Seite“.';
    return [el('p', 'general-hint', address), ...hooksPart(ctx)];
}

/** The offer shown right after the form was sent. */
export function signupPanel(ctx) {
    if (!nodeOf(ctx.funnel, 'welcome')) return [];
    return [el('p', 'general-hint', 'Erscheint direkt nach dem Absenden, unter dem Hinweis auf die Bestätigungs-E-Mail. Alle Felder leer: nur der Hinweis.'),
        setting(ctx, 'welcome', 'heading', 'Überschrift'), setting(ctx, 'welcome', 'text', 'Text', 'long'),
        setting(ctx, 'welcome', 'label', 'Beschriftung des Buttons'), setting(ctx, 'welcome', 'url', 'Ziel, z. B. /termin'),
        el('p', 'general-hint', 'Den Text der Bestätigungs-E-Mail änderst du unter Allgemein bei den E-Mail-Texten.')];
}

/** Texts of the thank-you page. */
export function thanksPanel(ctx) {
    const when = ctx.funnel.newsletterOnly ? 'der Bestätigung' : 'dem Download';
    return [el('p', 'general-hint', `Erscheint direkt nach ${when}. Der Button führt zum Ziel.`),
        setting(ctx, 'thanks', 'heading', 'Überschrift'), setting(ctx, 'thanks', 'text', 'Text', 'long'),
        setting(ctx, 'thanks', 'label', 'Beschriftung des Buttons')];
}

/** Name and address of the goal. */
export function goalPanel(ctx) {
    const node = nodeOf(ctx.funnel, 'goal');
    const input = (key, label, value) => field(`funnel-field-goal-${key}`, label, {
        value, error: ctx.errors[`goal.${key}`], change: text => ctx.edit(() => setGoal(ctx.funnel, key, text)),
    });
    return [el('p', 'general-hint', 'Wohin der Button der Dankeseite führt. Gezählt wird, wer klickt und wer danach einen Termin bucht.'),
        input('title', 'Name des Angebots', node?.title ?? ''), input('url', 'Ziel-Adresse, z. B. /termin', node?.settings?.url ?? '')];
}
