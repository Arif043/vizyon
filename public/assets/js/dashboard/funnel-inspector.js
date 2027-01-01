/** Side panel of the funnel diagram: numbers and settings of the selected step only. */
import { cuttable } from './funnel-edit.js';
import { el, number } from './funnel-edges.js';
import { EXTERNAL } from './funnel-external.js';
import { externalNumbers, externalSettings } from './funnel-external-panel.js';
import { bySource, edgeStat } from './funnel-flow.js';
import { handedOver, serviceName } from './funnel-followup.js';
import { TYPES, nodeOf, targets, typeLabel } from './funnel-rules.js';

const KINDS = { link: 'Kampagnenlink', page: 'Seite oder Blogbeitrag' };
const TARGETS = { link: 'Wert von utm_source im Link, z. B. linkedin', page: 'Pfad der Seite, z. B. /blog/mein-beitrag' };
const FIELDS = {
    source: node => (node.fixed ? [] : [['title', 'Name der Quelle'], ['kind', 'Art', KINDS], ['target', TARGETS[node.settings.kind] ?? TARGETS.link]]),
    magnet: () => [],
    optin: () => [['heading', 'Überschrift (Hook)'], ['intro', 'Einleitung (Story)', 'long'], ['headingB', 'Überschrift B für den Split-Test'], ['introB', 'Einleitung B für den Split-Test', 'long']],
    welcome: () => [['heading', 'Überschrift'], ['text', 'Text', 'long'], ['label', 'Beschriftung des Buttons'], ['url', 'Adresse, z. B. /termin']],
    confirm: () => [],
    thanks: () => [['heading', 'Überschrift'], ['text', 'Text', 'long'], ['label', 'Beschriftung des Buttons']],
    mail: () => [['day', 'Tage nach der Bestätigung', 'number'], ['subject', 'Betreff'], ['body', 'Text', 'long']],
    goal: () => [['title', 'Name des Angebots'], ['url', 'Adresse, z. B. /termin']],
    link: () => [['title', 'Name des Links'], ['target', 'Ziel: Pfad wie /termin oder Adresse mit https://']],
    reach: () => [],
    reachmail: () => [],
};
const HINTS = {
    source: node => (node.fixed ? 'Zählt alle Besucher, die zu keiner anderen Quelle passen.' : 'Besucher zählen zu dieser Quelle, wenn ihr Link oder ihre Einstiegsseite passt.'),
    magnet: () => 'Die Datei und ihr Formular änderst du unter „Lead-Magnete“.',
    welcome: () => 'Erscheint direkt nach dem Absenden des Formulars, unter dem Hinweis auf die E-Mail. Alle Felder leer: nur der Hinweis. Gezählt wird der erste Klick je Formular, ohne Cookies.',
    optin: node => (node.settings.path ? `Eigene Seite: ${node.settings.path}` : 'Ohne eigene Seite erscheint das Formular im Baustein der Website. Die Texte gelten nur für die eigene Seite.'),
    confirm: () => 'Der Text dieser E-Mail steht unter Allgemein bei den E-Mail-Texten.',
    thanks: (node, funnel) => `Erscheint direkt nach ${funnel.newsletterOnly ? 'der Bestätigung' : 'dem Download'}. Das Angebot braucht ein verbundenes Ziel.`,
    mail: (node, funnel) => (handedOver(funnel) ? `Entwurf: ${serviceName(funnel)} verschickt die Follow-ups, Vizyon sendet diese E-Mail nicht.` : `{title} im Text wird durch den Namen ${funnel.newsletterOnly ? 'der Anmeldung' : 'der Datei'} ersetzt. Nur Kontakte mit Newsletter-Einwilligung bekommen die E-Mail.`),
    goal: () => 'Wohin der Button der Dankeseite führt. Gezählt wird, wer klickt und wer danach einen Termin bucht.',
    link: () => 'Vizyon zählt jeden Klick und leitet zum Ziel weiter. Gespeichert werden nur Zahlen.',
    reach: (node, funnel) => `${handedOver(funnel) ? `${serviceName(funnel)} verschickt die Follow-ups; die Automation reagiert dort auf den Tag des Funnels.` : 'Vizyon verschickt die Follow-ups; dieser Schritt zeigt nur Zahlen.'} Die E-Mails und ihre Reihenfolge kommen aus der Automation.`,
    reachmail: () => 'Reihenfolge und Wartezeit kommen aus der Automation; du änderst sie dort.',
};

export class FunnelInspector {
    #root; #on;

    /** Bind the panel; `on` receives change, connect, disconnect, remove and close. */
    constructor(root, on) {
        this.#root = root;
        this.#on = on;
    }

    /** Show one step, or hide the panel without one. */
    render(funnel, node, view) {
        this.#root.hidden = !node;
        if (!node) return this.#root.replaceChildren();
        const active = this.#root.contains?.(document.activeElement) ? document.activeElement.id : '';
        const numbers = EXTERNAL.has(node.type) ? externalNumbers(funnel, node, view) : this.#numbers(funnel, node, view);
        const parts = [this.#head(funnel, node), ...this.#issues(node, view), numbers, this.#form(funnel, node, view), this.#links(funnel, node)];
        if (!node.fixed) parts.push(this.#button('Schritt entfernen', 'button button-secondary funnel-inspector-remove', () => this.#on.remove(node)));
        this.#root.replaceChildren(...parts);
        const again = active && this.#root.querySelector(`#${CSS.escape(active)}`);
        (again || this.#root.querySelector('h2')).focus({ preventScroll: true });
    }

    #head(funnel, node) {
        const head = el('header', 'funnel-inspector-head');
        const title = el('h2', '', node.title);
        title.id = 'funnel-inspector-title';
        title.tabIndex = -1;
        const text = el('div');
        text.append(el('p', 'general-hint', typeLabel(funnel, node)), title);
        head.append(text, this.#button('Schließen', 'button button-quiet', () => this.#on.close()));
        return head;
    }

    #issues(node, view) {
        return (view.issues.byNode[node.id] ?? []).map(text => el('p', 'funnel-inspector-issue', text));
    }

    #numbers(funnel, node, view) {
        const section = el('section', 'funnel-inspector-part');
        section.append(el('h3', '', `Zahlen der letzten ${view.days} Tage`));
        const reached = view.totals[node.id] ?? 0;
        if (node.type === 'magnet') section.append(el('p', 'general-hint', 'Der Lead-Magnet zählt nicht selbst. Seine Wirkung siehst du an der Eintragungsseite.'));
        else if (reached === 0) section.append(el('p', 'general-hint', 'Noch keine Zahlen für diesen Schritt.'));
        else section.append(el('p', 'funnel-inspector-figure', `${number(reached)} ${TYPES[node.type].count}`), ...this.#onward(funnel, node, view), ...this.#sources(funnel, node));
        if (node.type === 'optin' && funnel.test) section.append(el('p', '', test(funnel.test)));
        return section;
    }

    #onward(funnel, node, view) {
        return funnel.edges.filter(edge => edge.from === node.id && edgeStat(funnel, view.totals, edge)).map(edge => {
            const stat = edgeStat(funnel, view.totals, edge);
            const to = nodeOf(funnel, edge.to).title;
            if (stat.branch) return el('p', '', `„${to}“: ${number(stat.count)} Klicks${stat.rate === null ? '' : ` (${number(stat.rate)} % der Eingetragenen)`}`);
            if (stat.rate === null) return el('p', '', `Weiter zu „${to}“: ${number(stat.count)}`);
            const goal = stat.benchmark ? ` Richtwert: ${stat.benchmark} %.` : '';
            return el('p', '', `Weiter zu „${to}“: ${number(stat.count)} (${number(stat.rate)} %). Abgesprungen: ${number(stat.lost)}.${goal}`);
        });
    }

    #sources(funnel, node) {
        const rows = bySource(funnel, node.id);
        if (node.type === 'source' || !rows.length) return [];
        const table = el('table', 'funnel-inspector-table');
        table.append(el('caption', '', 'Wie weit die Besucher jeder Quelle kommen'));
        const head = table.createTHead().insertRow();
        for (const text of ['Quelle', 'Hier', 'Anteil']) head.append(Object.assign(el('th', '', text), { scope: 'col' }));
        const body = table.createTBody();
        for (const row of rows) {
            const share = `${number(Math.round(row.count / row.visitors * 1000) / 10)} %`;
            body.insertRow().append(Object.assign(el('th', '', row.title), { scope: 'row' }), el('td', '', number(row.count)), el('td', '', share));
        }
        return [table];
    }

    #form(funnel, node, view) {
        const form = el('form', 'funnel-inspector-part');
        form.noValidate = true;
        form.addEventListener('submit', event => event.preventDefault());
        form.append(el('h3', '', 'Einstellungen'), el('p', 'general-hint', HINTS[node.type](node, funnel)));
        for (const [key, label, kind] of FIELDS[node.type](node)) form.append(this.#field(node, key, label, kind, view.errors[`${node.id}.${key}`]));
        form.append(...externalSettings(funnel, node, this.#on.change));
        return form;
    }

    #field(node, key, label, kind, error) {
        const wrap = el('div', 'campaign-field');
        const input = this.#input(kind);
        input.id = `funnel-field-${key}`;
        input.value = String((key === 'title' ? node.title : node.settings?.[key]) ?? '');
        if (input.selectedIndex === -1) input.selectedIndex = 0;
        input.addEventListener(typeof kind === 'object' ? 'change' : 'input', () => this.#on.change(node, key, input.value));
        const caption = el('label', '', label);
        caption.htmlFor = input.id;
        wrap.append(caption, input);
        if (error) wrap.append(this.#error(input, error));
        return wrap;
    }

    #error(input, text) {
        const error = el('p', 'field-error', text);
        error.id = `${input.id}-error`;
        input.setAttribute('aria-invalid', 'true');
        input.setAttribute('aria-describedby', error.id);
        return error;
    }

    #input(kind) {
        if (typeof kind === 'object') {
            const select = el('select');
            for (const [value, text] of Object.entries(kind)) select.append(new Option(text, value));
            return select;
        }
        if (kind === 'long') return Object.assign(el('textarea'), { rows: 4 });
        return Object.assign(el('input'), kind === 'number' ? { type: 'number', min: '0', max: '90' } : { type: 'text' });
    }

    #links(funnel, node) {
        const section = el('section', 'funnel-inspector-part');
        const edges = funnel.edges.filter(edge => edge.from === node.id);
        section.append(el('h3', '', 'Nächste Schritte'));
        if (!edges.length) section.append(el('p', 'general-hint', node.type === 'goal' ? 'Das Ziel ist das Ende dieses Funnels.' : 'Noch keiner.'));
        for (const edge of edges) {
            const row = el('p', 'funnel-inspector-link');
            row.append(el('span', '', nodeOf(funnel, edge.to).title));
            if (cuttable(funnel, edge)) row.append(this.#button('Lösen', 'button button-secondary', () => this.#on.disconnect(edge)));
            section.append(row);
        }
        const open = targets(funnel, node);
        if (open.length) section.append(this.#connect(node, open));
        return section;
    }

    #connect(node, open) {
        const wrap = el('div', 'campaign-field');
        const select = el('select');
        select.id = 'funnel-field-connect';
        select.append(new Option('Schritt wählen …', ''), ...open.map(other => new Option(`${TYPES[other.type].label}: ${other.title}`, other.id)));
        select.addEventListener('change', () => select.value && this.#on.connect(node.id, select.value));
        const caption = el('label', '', 'Verbinden mit');
        caption.htmlFor = select.id;
        wrap.append(caption, select);
        return wrap;
    }

    #button(text, className, action) {
        const button = el('button', className, text);
        button.type = 'button';
        button.addEventListener('click', action);
        return button;
    }
}

function test(result) {
    const side = (name, part) => `${name} ${number(part.rate)} % (${number(part.requests)} von ${number(part.views)})`;
    const verdict = !result.enough ? 'Noch zu wenige Aufrufe für eine Aussage.' : !result.significant ? 'Der Unterschied kann noch Zufall sein.' : `${result.leader.toUpperCase()} liegt vorn.`;
    return `Split-Test: ${side('A', result.a)}, ${side('B', result.b)}. ${verdict}`;
}
