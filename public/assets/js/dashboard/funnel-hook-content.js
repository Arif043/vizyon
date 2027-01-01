/** The part "Auf der Seite" of a hook: the standard fields, or the form of the funnel template of the sign-up page. */
import { ElementForm } from './element-form.js';
import { elementValues } from './element-values.js';
import { el } from './funnel-dom.js';
import { putValues, templateOf, valuesOf } from './funnel-template.js';

/** Drawn forms; their image previews are released once the panel has been rebuilt without them. */
const drawn = new Set();

function release() {
    for (const form of drawn) {
        if (form.root.isConnected) continue;
        form.media.dispose();
        drawn.delete(form);
    }
}

/** `standard` builds the built-in fields; it is used while the sign-up page has no `funnel` block. */
export function contentPart(ctx, hook, index, standard) {
    const template = templateOf(ctx.funnel);
    if (!template) {
        return [el('p', 'general-hint', 'Standardfelder. Eine andere Vorlage wählst du im Schritt „Formular“ unter „Seite wählen“.'), ...standard()];
    }
    const fallback = index === 0 ? '' : ' Leere Felder: wie beim ersten Aufhänger.';
    const hint = el('p', 'general-hint', `Aus der Vorlage „${template.label}“. Die Vorlage wählst du im Schritt „Formular“.${fallback}`);
    return [hint, templateForm(ctx, hook, index, template)];
}

function templateForm(ctx, hook, index, template) {
    const prefix = `funnel-content-${hook.id}`;
    const root = el('div', 'funnel-content');
    root.append(...shell(prefix));
    let form = null;
    release();
    const changed = () => ctx.edit(() => putValues(ctx.funnel, hook, elementValues(template.elements, form.state), template));
    form = new ElementForm(root, changed, prefix);
    form.live = false;
    form.basePath = ctx.api?.basePath ?? '';
    drawn.add(form);
    form.render(template.elements, true, valuesOf(ctx.funnel, hook, template), ctx.funnel.media ?? []);
    const start = `optin.hooks.${index}.values.`;
    const errors = Object.entries(ctx.errors).filter(([key]) => key.startsWith(start))
        .map(([key, text]) => [`elements.${key.slice(start.length)}`, text]);
    if (errors.length) form.errors(Object.fromEntries(errors));
    return root;
}

/** The parts a generated element form looks for. */
function shell(prefix) {
    const parts = [['p', 'status', 'general-hint'], ['p', 'readonly', 'general-hint'], ['ul', 'errors', 'field-error'], ['fieldset', 'fields', 'funnel-content-fields']]
        .map(([tag, name, className]) => Object.assign(el(tag, className), { id: `${prefix}-${name}` }));
    parts[0].setAttribute('role', 'status');
    parts[1].hidden = true;
    return parts;
}
