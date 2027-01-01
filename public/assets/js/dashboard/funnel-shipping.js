/** Settings section "Versand": who sends the follow-ups; only with the newsletter service also automation and tags. */
import { button, el, field } from './funnel-dom.js';
import { everyContact, followUpIssues, tagNames } from './funnel-issues.js';
import { handedOver, serviceName } from './funnel-model.js';
import { automationField } from './funnel-panel-service.js';

/** Builds the section for one funnel draft. */
export function shippingPanel(ctx) {
    const funnel = ctx.funnel;
    const warnings = [...followUpIssues(funnel).filter(text => !Object.values(ctx.errors).includes(text)),
        ...everyContact(funnel).map(item => `Jeder an ${serviceName(funnel)} übertragene Kontakt bekommt zusätzlich die Automation „${item.name}“: Sie startet bei jedem neuen Kontakt.`)];
    const handed = handedOver(funnel) ? [automationField(ctx), ...tags(ctx)] : storedTags(ctx);
    return [senders(ctx), ...warnings.map(text => el('p', 'funnel-issue', text)), ...handed];
}

const set = (ctx, key, value, redraw = true) => ctx.edit(() => { ctx.funnel.followUp = { ...ctx.funnel.followUp, [key]: value }; }, redraw);

function senders(ctx) {
    const funnel = ctx.funnel;
    const box = el('fieldset', 'funnel-choices');
    const name = serviceName(funnel);
    const ready = funnel.newsletter?.service?.configured || handedOver(funnel);
    box.append(el('legend', '', 'Wer verschickt die Follow-ups?'),
        radio(ctx, 'vizyon', 'Follow-up verschickt Vizyon', !handedOver(funnel), false),
        radio(ctx, 'newsletter', `Follow-up verschickt der Newsletter-Dienst (${name})`, handedOver(funnel), !ready));
    const hint = handedOver(funnel)
        ? `Vizyon sendet keine eigene Reihe. Bereits geplante E-Mails entfallen mit dem Speichern. Die Automation baust du in ${name}.`
        : `Vizyon sendet die E-Mails aus dem Follow-up. Starte in ${name} keine Follow-up-Automation für diese Kontakte.`;
    box.append(el('p', 'general-hint', ready ? hint : `${name} ist nicht eingerichtet und lässt sich deshalb nicht wählen.`));
    if (ctx.errors['followUp.sender']) box.append(el('p', 'field-error', ctx.errors['followUp.sender']));
    return box;
}

function radio(ctx, value, text, checked, disabled) {
    const input = Object.assign(el('input'), { type: 'radio', name: 'funnel-sender', id: `funnel-sender-${value}`, checked, disabled });
    input.addEventListener('change', () => set(ctx, 'sender', value));
    const label = el('label', 'funnel-choice');
    label.append(input, el('span', '', text));
    return label;
}

/** Tags stored from before keep working while Vizyon sends, so they are named and can be removed. */
function storedTags(ctx) {
    const chosen = ctx.funnel.followUp.tags;
    if (!chosen.length) return [];
    return [el('p', 'general-hint', `Gespeicherte Tags werden weiterhin übertragen: ${chosen.join(', ')}`),
        button('Tags entfernen', 'button button-secondary', () => set(ctx, 'tags', []))];
}

function tags(ctx) {
    const funnel = ctx.funnel;
    const chosen = funnel.followUp.tags;
    const input = field('funnel-tags', `Tags in ${serviceName(funnel)}, durch Komma getrennt`, {
        value: chosen.join(', '), error: ctx.errors['followUp.tags'],
        hint: 'Kontakte dieses Funnels bekommen sie zusätzlich zu den Tags für alle. Neue Namen werden beim Übertragen angelegt; schon übertragene Kontakte bekommen sie nicht nachträglich.',
        change: value => set(ctx, 'tags', tagNames(value), false),
    });
    return [input, known(ctx, chosen)];
}

function known(ctx, chosen) {
    const names = ctx.funnel.newsletter?.tags ?? [];
    if (!names.length) return el('p', 'general-hint', 'Noch keine vorhandenen Tags abgerufen. Den Namen kannst du eintippen.');
    const box = el('fieldset', 'funnel-choices funnel-tag-list');
    box.append(el('legend', '', 'Vorhandene Tags'));
    const lower = chosen.map(name => name.toLowerCase());
    names.forEach((name, index) => {
        const check = Object.assign(el('input'), { type: 'checkbox', id: `funnel-tag-${index}`, checked: lower.includes(name.toLowerCase()) });
        check.addEventListener('change', () => {
            const current = ctx.funnel.followUp.tags;
            set(ctx, 'tags', check.checked ? [...current, name] : current.filter(other => other.toLowerCase() !== name.toLowerCase()));
        });
        const label = el('label', 'funnel-choice');
        label.append(check, el('span', '', name));
        box.append(label);
    });
    return box;
}
