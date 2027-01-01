/** Panels of the visitor pages: sign-up form, page after signing up, thank-you page and goal. */
import { el, field } from './funnel-dom.js';
import { templateOf } from './funnel-template.js';
import { nodeOf, setGoal, syncGoal } from './funnel-model.js';
import { funnelName, targetFields, targetId, wayLines } from './funnel-targets.js';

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

/** Which page of "Inhalt" shows this step; without one Vizyon's built-in page or block is used. */
export function pagePart(ctx, id) {
    const node = nodeOf(ctx.funnel, id);
    const choices = ctx.funnel.pageChoices ?? [];
    const select = field(`funnel-field-${id}-page`, 'Seite wählen', {
        kind: 'select', value: node.settings?.page ?? '', error: ctx.errors[`${id}.page`],
        choices: [['', 'Eingebaute Seite'], ...choices.map(page => [page.key, `${page.funnel && id === 'optin' ? `Vorlage: ${page.funnel.label}` : page.label} (${page.path})`])],
        hint: 'Eine Seite aus „Inhalt“. Das Website-Template muss den Funnel-Baustein einbinden.',
        change: value => ctx.edit(() => { node.settings = { ...node.settings, page: value }; }, true),
    });
    const page = choices.find(choice => choice.key === node.settings?.page);
    if (!page) return [select];
    const edit = el('a', 'button button-secondary', 'Seite bearbeiten');
    edit.setAttribute('href', `#content/${page.key}`);
    return [select, el('p', 'general-hint', `Pfad: ${page.path}`), edit];
}

/** The address of the opt-in page and its content page. */
export function formPanel(ctx) {
    const path = nodeOf(ctx.funnel, 'optin').settings.path;
    const address = path ? `Eigene Seite: ${path}` : 'Noch keine eigene Seite. Die Texte gelten nur für sie; Pfad anlegen unter Einstellungen, „Formular und Seite“.';
    const own = nodeOf(ctx.funnel, 'optin').settings.page ? [] : [el('p', 'general-hint', address)];
    return [...pagePart(ctx, 'optin'), ...own,
        el('p', 'general-hint', templateOf(ctx.funnel)
            ? `Die Vorlage „${templateOf(ctx.funnel).label}“ bestimmt, welche Inhalte jeder Aufhänger füllt (Schritt „Aufhänger“).`
            : 'Überschrift und Einleitung der Seite kommen vom Aufhänger, über den die Besucher da sind (Schritt „Aufhänger“).')];
}

/** The offer shown right after the form was sent. */
export function signupPanel(ctx) {
    if (!nodeOf(ctx.funnel, 'welcome')) return [];
    return [el('p', 'general-hint', 'Erscheint direkt nach dem Absenden, unter dem Hinweis auf die Bestätigungs-E-Mail. Alle Felder leer: nur der Hinweis.'),
        ...pagePart(ctx, 'welcome'),
        setting(ctx, 'welcome', 'heading', 'Überschrift'), setting(ctx, 'welcome', 'text', 'Text', 'long'),
        setting(ctx, 'welcome', 'label', 'Beschriftung des Buttons'), ...welcomeTarget(ctx),
        ...wayLines(ctx.funnel, 'out', ['welcome']).map(text => el('p', 'general-hint', text)),
        el('p', 'general-hint', 'Den Text der Bestätigungs-E-Mail änderst du unter E-Mails bei den Systemtexten.')];
}

function welcomeTarget(ctx) {
    const node = nodeOf(ctx.funnel, 'welcome');
    return targetFields(ctx, { id: 'funnel-field-welcome-url', label: 'Ziel, z. B. /termin', value: node.settings?.url ?? '', error: ctx.errors['welcome.url'],
        change: url => { node.settings = { ...node.settings, url }; } });
}

/** The target of the thank-you page's button is the goal; both panels change the same value. */
function goalTarget(ctx, id) {
    return targetFields(ctx, { id, label: 'Ziel-Adresse, z. B. /termin', value: nodeOf(ctx.funnel, 'goal')?.settings?.url ?? '', error: ctx.errors['goal.url'],
        change: url => setGoal(ctx.funnel, 'url', url) });
}

/** Texts of the thank-you page. */
export function thanksPanel(ctx) {
    const when = ctx.funnel.newsletterOnly ? 'der Bestätigung' : 'dem Download';
    return [el('p', 'general-hint', `Erscheint direkt nach ${when}. Der Button führt zum Ziel.`),
        ...goalTarget(ctx, 'funnel-field-thanks-target'),
        ...pagePart(ctx, 'thanks'),
        setting(ctx, 'thanks', 'heading', 'Überschrift'), setting(ctx, 'thanks', 'text', 'Text', 'long'),
        setting(ctx, 'thanks', 'label', 'Beschriftung des Buttons')];
}

/** Name and address of the goal. */
export function goalPanel(ctx) {
    const node = nodeOf(ctx.funnel, 'goal');
    const chosen = targetId(node?.settings?.url);
    const name = field('funnel-field-goal-title', 'Name des Angebots', {
        value: node?.title ?? '', error: ctx.errors['goal.title'], change: text => ctx.edit(() => setGoal(ctx.funnel, 'title', text)),
    });
    const target = chosen ? `Der Button führt auf die erste Seite von „${funnelName(ctx.funnel, chosen)}“.` : 'Wohin der Button der Dankeseite führt.';
    return [el('p', 'general-hint', `${target} Gezählt wird, wer klickt und wer danach einen Termin bucht.`),
        name, ...goalTarget(ctx, 'funnel-field-goal-url'), ...wayLines(ctx.funnel, 'out', ['goal']).map(text => el('p', 'general-hint', text))];
}
