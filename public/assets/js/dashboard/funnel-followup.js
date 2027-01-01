/** Who sends the follow-up e-mails of a funnel, and the tags its contacts get in the newsletter service. */
import { el } from './funnel-edges.js';

/** True when the newsletter service sends the follow-ups of this funnel. */
export const handedOver = funnel => funnel.followUp?.sender === 'newsletter';

/** The provider's display name, as the server names it. */
export const serviceName = funnel => funnel.newsletter?.service?.name ?? 'Newsletter-Dienst';

/** What keeps the handover from working, plus the server's messages for these fields. */
export function followUpIssues(funnel, errors = {}) {
    const found = ['followUp.sender', 'followUp.tags'].map(key => errors[key]).filter(Boolean);
    const setting = funnel.followUp;
    const service = funnel.newsletter?.service;
    if (!setting || !service) return found;
    const name = serviceName(funnel);
    const relevant = handedOver(funnel) || setting.tags.length > 0;
    if (handedOver(funnel) && !service.configured) found.push(`${name} ist nicht eingerichtet: Es verschickt niemand Follow-ups.`);
    if (relevant && !setting.consent) found.push(`Ohne Newsletter-Einwilligung beim Angebot bekommt ${name} keine Kontakte.`);
    if (service.configured && setting.tags.length && !service.tags) found.push(`Für Tags fehlt die Profil-Angabe von ${name}: Die Übertragung aller Kontakte pausiert.`);
    if (handedOver(funnel) && !setting.tags.length) found.push(`Ohne Tag kann ${name} keine eigene Automation für diesen Funnel starten.`);
    return found;
}

/** Active automations that start for every new contact, so also for each one this funnel transfers. */
export function everyContact(funnel) {
    if (!funnel.followUp?.consent || !funnel.newsletter?.service?.configured) return [];
    return (funnel.newsletter.automations ?? []).filter(item => item.status === 'active' && item.trigger === 'new_contact');
}

/** Names typed with commas, each once. */
export const tagNames = text => [...new Map(text.split(',').map(name => name.trim()).filter(Boolean).map(name => [name.toLowerCase(), name])).values()];

export class FollowUpPanel {
    #root; #change;

    /** Bind the panel; `change(key, value)` receives `sender` or `tags`. */
    constructor(root, change) {
        this.#root = root;
        this.#change = change;
    }

    /** Draw the setting of one funnel; focus stays on the control the user just used. */
    render(funnel, errors = {}) {
        this.#root.hidden = !funnel.followUp;
        if (!funnel.followUp) return this.#root.replaceChildren();
        const active = this.#root.contains?.(document.activeElement) ? document.activeElement.id : '';
        this.#root.replaceChildren(this.#senders(funnel, errors['followUp.sender']), ...this.#warnings(funnel), this.#tags(funnel, errors['followUp.tags']));
        if (active) this.#root.querySelector(`#${CSS.escape(active)}`)?.focus({ preventScroll: true });
    }

    #senders(funnel, error) {
        const set = el('fieldset', 'funnel-choices');
        const name = serviceName(funnel);
        const ready = funnel.newsletter?.service?.configured || handedOver(funnel);
        set.append(el('legend', '', 'Follow-up-E-Mails'),
            this.#radio('vizyon', 'Follow-up verschickt Vizyon', !handedOver(funnel), false),
            this.#radio('newsletter', `Follow-up verschickt der Newsletter-Dienst (${name})`, handedOver(funnel), !ready));
        const hint = handedOver(funnel)
            ? `Vizyon sendet keine eigene Reihe; die E-Mails im Diagramm sind Entwürfe. Bereits geplante E-Mails entfallen mit dem Speichern. Die Automation baust du in ${name}.`
            : `Vizyon sendet die E-Mails aus dem Diagramm. Starte in ${name} keine Follow-up-Automation für diese Kontakte.`;
        set.append(el('p', 'general-hint', ready ? hint : `${name} ist nicht eingerichtet und lässt sich deshalb nicht wählen.`));
        if (error) set.append(el('p', 'field-error', error));
        return set;
    }

    #warnings(funnel) {
        return everyContact(funnel).map(item => el('p', 'funnel-inspector-issue',
            `Jeder an ${serviceName(funnel)} übertragene Kontakt bekommt zusätzlich die Automation „${item.name}“: Sie startet bei jedem neuen Kontakt.`));
    }

    #radio(value, text, checked, disabled) {
        const input = Object.assign(el('input'), { type: 'radio', name: 'funnel-sender', id: `funnel-sender-${value}`, checked, disabled });
        input.addEventListener('change', () => this.#change('sender', value));
        const label = el('label', 'funnel-choice');
        label.append(input, el('span', '', text));
        return label;
    }

    #tags(funnel, error) {
        const wrap = el('div', 'campaign-field');
        const chosen = funnel.followUp.tags;
        const input = Object.assign(el('input'), { type: 'text', id: 'funnel-tags', value: chosen.join(', ') });
        input.addEventListener('change', () => this.#change('tags', tagNames(input.value)));
        const label = el('label', '', `Tags in ${serviceName(funnel)}, durch Komma getrennt`);
        label.htmlFor = input.id;
        const hint = el('p', 'general-hint', 'Kontakte dieses Funnels bekommen sie zusätzlich zu den Tags für alle. Neue Namen werden beim Übertragen angelegt; schon übertragene Kontakte bekommen sie nicht nachträglich.');
        hint.id = 'funnel-tags-hint';
        input.setAttribute('aria-describedby', hint.id);
        wrap.append(label, input, hint, this.#known(funnel, chosen));
        if (error) {
            input.setAttribute('aria-invalid', 'true');
            wrap.append(el('p', 'field-error', error));
        }
        return wrap;
    }

    #known(funnel, chosen) {
        const known = funnel.newsletter?.tags ?? [];
        if (!known.length) return el('p', 'general-hint', 'Noch keine vorhandenen Tags abgerufen. Den Namen kannst du eintippen.');
        const set = el('fieldset', 'funnel-choices funnel-tag-list');
        set.append(el('legend', '', 'Vorhandene Tags'));
        const lower = chosen.map(name => name.toLowerCase());
        known.forEach((name, index) => {
            const box = Object.assign(el('input'), { type: 'checkbox', id: `funnel-tag-${index}`, checked: lower.includes(name.toLowerCase()) });
            box.addEventListener('change', () => this.#change('tags', box.checked ? [...chosen, name] : chosen.filter(other => other.toLowerCase() !== name.toLowerCase())));
            const label = el('label', 'funnel-choice');
            label.append(box, el('span', '', name));
            set.append(label);
        });
        return set;
    }
}
