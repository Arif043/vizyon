/** Offers without an own page: right after signing up, on the thank-you page and the goal behind its button. */
import { el, field } from './funnel-dom.js';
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

/** The offer shown right after the form was sent. */
export function signupPanel(ctx) {
    if (!nodeOf(ctx.funnel, 'welcome')) return [];
    return [el('p', 'general-hint', 'Erscheint direkt nach dem Absenden, unter dem Hinweis auf die Bestätigungs-E-Mail. Alle Felder leer: nur der Hinweis.'),
        setting(ctx, 'welcome', 'heading', 'Überschrift'), setting(ctx, 'welcome', 'text', 'Text', 'long'),
        setting(ctx, 'welcome', 'label', 'Beschriftung des Buttons'), ...welcomeTarget(ctx),
        ...wayLines(ctx.funnel, 'out', ['welcome']).map(text => el('p', 'general-hint', text))];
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

/** The button below the texts of the thank-you page. */
export function thanksPanel(ctx) {
    return [el('p', 'general-hint', 'Ein Button auf der Dankeseite führt zum Ziel. Ohne Überschrift und Beschriftung erscheint er nicht.'),
        ...goalTarget(ctx, 'funnel-field-thanks-target'),
        setting(ctx, 'thanks', 'heading', 'Überschrift über dem Button'), setting(ctx, 'thanks', 'text', 'Text', 'long'),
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
