/** What a funnel still lacks, each problem with the panel that solves it; also the warnings about the newsletter service. */
import { automationOf } from './funnel-external.js';
import { hooksOf } from './funnel-hooks.js';
import { handedOver, mails, nodeOf, ofType, offersGoal, serviceName } from './funnel-model.js';

/** The panel that holds a server error "<step>.<field>", or "" for an error of the whole funnel. */
export function panelOf(key) {
    const id = key.split('.')[0];
    if (id === 'followUp') return 'shipping';
    if (id === 'other' || /^s[a-f0-9]{8}$/.test(id)) return 'sources';
    if (/^(m\d+|l[a-f0-9]+|reach|r\d)$/.test(id)) return 'followup';
    return { optin: 'form', welcome: 'signup', confirm: 'signup', thanks: 'thanks', goal: 'goal' }[id] ?? '';
}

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

/** Every problem as {step, text}; server errors come first. */
export function issues(funnel, errors = {}) {
    const server = Object.entries(errors).filter(([key]) => !key.startsWith('followUp.')).map(([key, text]) => ({ step: panelOf(key), text }));
    const shipping = followUpIssues(funnel, errors).map(text => ({ step: 'shipping', text }));
    return [...server, ...sources(funnel), ...hooks(funnel), ...goal(funnel), ...followUp(funnel), ...shipping];
}

const blank = value => String(value ?? '').trim() === '';
const found = (step, text) => [{ step, text }];

function sources(funnel) {
    return ofType(funnel, 'source').filter(node => node.id !== 'other' && blank(node.settings?.target))
        .flatMap(node => found('sources', `Quelle „${node.title}“ lässt sich ohne Angabe nicht zählen.`));
}

function hooks(funnel) {
    return hooksOf(funnel).slice(1).filter(hook => blank(hook.heading) && blank(hook.intro))
        .flatMap(hook => found('form', `Aufhänger „${hook.name}“ hat keine eigenen Texte und zeigt die des ersten.`));
}

function goal(funnel) {
    const node = nodeOf(funnel, 'goal');
    if (offersGoal(funnel)) return blank(node?.settings?.url) ? found('goal', 'Beim Ziel fehlt die Adresse.') : [];
    if (!blank(node?.settings?.url)) return found('thanks', 'Das Ziel ist noch nicht aktiv: Auf der Dankeseite fehlen Überschrift und Button.');
    return found('goal', 'Kein Ziel: Die Dankeseite führt zu keinem Angebot.');
}

function followUp(funnel) {
    const { sent, drafts } = mails(funnel);
    const list = [];
    if (!handedOver(funnel)) {
        if (sent.some(mail => blank(mail.subject))) list.push(...found('followup', 'Bei einer E-Mail fehlt der Betreff.'));
        if (drafts.length) list.push(...found('followup', `${drafts.length === 1 ? '1 Entwurf wird' : `${drafts.length} Entwürfe werden`} nicht gesendet.`));
        if (sent.length && funnel.followUp && !funnel.followUp.consent) list.push(...found('followup', 'Ohne Newsletter-Einwilligung beim Angebot bekommt niemand die E-Mails.'));
    }
    for (const link of ofType(funnel, 'link')) if (blank(link.settings?.target)) list.push(...found('followup', `Beim Link „${link.title}“ fehlt das Ziel.`));
    const reach = nodeOf(funnel, 'reach');
    if (reach && funnel.newsletter?.fetchedAt && !automationOf(funnel, reach.settings.automation)) {
        list.push(...found('followup', 'Die gewählte Automation steht nicht mehr im letzten Abruf.'));
    }
    return list;
}
