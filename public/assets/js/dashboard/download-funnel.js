import { elementNode } from './element-core.js';

const number = new Intl.NumberFormat('de-DE'); const percent = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 1 });
const dayFormat = new Intl.DateTimeFormat('de-DE', { dateStyle: 'medium', timeZone: 'UTC' });
const hints = {
    optin: 'Engpass: die Eintragung. Zu wenige Besucher fordern die Datei an. Prüfe zuerst Überschrift und Versprechen der Seite und teste eine zweite Überschrift (Split-Test unter „Eigene Seite“). Passt beides, kommen vielleicht die falschen Besucher: Sieh dir die Herkunft an.',
    confirmation: 'Engpass: die Bestätigung. Viele tragen sich ein, öffnen aber den Link in der E-Mail nicht. Prüfe Betreff und Text der E-Mail „Download-Bestätigung“ (Allgemein → E-Mail-Texte) und ob sie im Spam landet.',
    nextStep: 'Engpass: der nächste Schritt. Die Datei wird geladen, aber kaum jemand klickt weiter. Prüfe, ob das Angebot nach dem Download die logische nächste Stufe ist und ob die Überschrift ein konkretes Ergebnis nennt.',
};
const share = (rate, of) => rate === null ? '' : `${percent.format(rate)} % ${of}`;

/** The funnel report: per offer the steps from form view to booked appointment, the weakest step, the split test and where contacts come from. */
export class FunnelView {
    constructor(owner) {
        this.owner = owner; this.get = owner.get; this.generation = 0;
        this.get('funnel-period').addEventListener('change', () => this.load());
    }
    async load() {
        const generation = ++this.generation; this.owner.retry = () => this.load(); this.owner.begin('Funnel wird geladen …', true);
        try {
            const data = await this.owner.api.request(`/api/v1/admin/downloads/funnel?days=${encodeURIComponent(this.get('funnel-period').value || '30')}`);
            if (generation === this.generation) { this.owner.finish(); this.render(data); }
        } catch (error) {
            if (generation === this.generation) { this.owner.finish(); this.get('funnel-list').hidden = true; this.owner.error(error); }
        }
    }
    render(data) {
        const offers = data.offers.filter(offer => offer.requiresEmail); this.data = data;
        this.get('funnel-empty').hidden = offers.length > 0; this.get('funnel-list').hidden = offers.length === 0;
        this.get('funnel-list').replaceChildren(...offers.map(offer => this.card(offer)));
    }
    card(offer) {
        const card = elementNode('li', '', 'download-funnel-card'); const header = elementNode('header', '', 'campaign-header');
        const title = elementNode('h3'); const link = elementNode('a', offer.title); link.href = `#downloads/${offer.id}`; link.dataset.downloadLink = ''; title.append(link);
        const chip = elementNode('span', offer.published ? 'Veröffentlicht' : 'Entwurf', 'campaign-state'); chip.dataset.status = offer.published ? 'active' : 'draft';
        header.append(title, chip); card.append(header, this.steps(offer), elementNode('p', this.verdict(offer), 'cms-notice'));
        if (offer.hasSeries || offer.totals.mails > 0) card.append(elementNode('p', `Follow-up-E-Mails: ${number.format(offer.totals.mails)} gesendet, ${number.format(offer.totals.unsubscribes)} ${offer.totals.unsubscribes === 1 ? 'Abmeldung' : 'Abmeldungen'}.`, 'general-hint'));
        if (offer.test) card.append(this.test(offer.test));
        if (offer.sources.length) card.append(this.origins('Herkunft der Kontakte', 'Herkunft', offer.sources, 'Direkt oder unbekannt'));
        if (offer.entries.length) card.append(this.origins('Einstiegsseiten', 'Seite', offer.entries, 'Unbekannt'));
        return card;
    }
    steps(offer) {
        const { totals, rates } = offer; const marks = this.data.benchmarks; const list = elementNode('ol', '', 'download-funnel-steps');
        const rows = [['Formular gesehen', totals.views, ''], ['Eingetragen', totals.requests, share(rates.optin, `der Besucher · Richtwert ab ${marks.optin} %`)],
            ['Adresse bestätigt', totals.confirmations, share(rates.confirmation, `der Eingetragenen · Richtwert ab ${marks.confirmation} %`)],
            ...(offer.hasNextStep || totals.nextSteps > 0 ? [['Nächsten Schritt geklickt', totals.nextSteps, share(rates.nextStep, `der Bestätigten · Richtwert ab ${marks.nextStep} %`)]] : []),
            ['Termin gebucht', totals.bookings, share(rates.booking, 'der Bestätigten')]];
        const most = Math.max(1, ...rows.map(row => row[1]));
        for (const [label, count, rate] of rows) {
            const item = elementNode('li'); const bar = document.createElement('progress'); bar.max = most; bar.value = count; bar.setAttribute('aria-hidden', 'true');
            item.append(elementNode('span', label, 'download-funnel-label'), elementNode('strong', number.format(count)), bar, elementNode('span', rate, 'general-hint')); list.append(item);
        }
        return list;
    }
    /** One sentence on where the funnel stands: the weakest step, all fine, or too few visitors to tell. */
    verdict(offer) {
        if (offer.bottleneck) return hints[offer.bottleneck];
        const { totals } = offer; // A step is judged only with enough people in the step before it.
        const lacks = [['Besucher', totals.views], ['Eintragungen', totals.requests], ...(offer.hasNextStep ? [['bestätigte Kontakte', totals.confirmations]] : [])].find(step => step[1] < this.data.sample);
        if (lacks) return `Noch zu wenige ${lacks[0]} für eine Aussage: ${number.format(lacks[1])} von mindestens ${this.data.sample} im Zeitraum.${lacks[0] === 'Besucher' ? ' Bring zuerst mehr Besucher auf die Seite.' : ''}`;
        return offer.hasNextStep ? 'Alle Stufen liegen über den Richtwerten. Mehr Besucher bringen jetzt mehr als weiteres Feilen.' : 'Eintragung und Bestätigung liegen über den Richtwerten. Es fehlt ein nächster Schritt nach dem Download, zum Beispiel das Erstgespräch.';
    }
    test(test) {
        const box = elementNode('section', '', 'download-funnel-test'); box.append(elementNode('h4', 'Split-Test der Überschrift'));
        const row = (name, side) => `${name}: ${number.format(side.requests)} von ${number.format(side.views)} Besuchern eingetragen${side.rate === null ? '' : ` (${percent.format(side.rate)} %)`}`;
        const list = elementNode('ul'); list.append(elementNode('li', row('A, erste Überschrift', test.a)), elementNode('li', row('B, zweite Überschrift', test.b)));
        const name = test.leader === 'b' ? 'B' : 'A';
        const result = !test.enough ? `Noch kein Ergebnis: Jede Variante braucht mindestens ${this.data.testViews} Besucher.`
            : test.significant ? `Variante ${name} liegt klar vorn. ${name === 'B' ? 'Übernimm die zweite Überschrift als erste' : 'Behalte die erste Überschrift'} und teste die nächste Idee.`
            : 'Der Unterschied kann Zufall sein. Lass den Test weiterlaufen oder teste eine deutlich andere Überschrift.';
        box.append(list, elementNode('p', result), elementNode('p', test.since ? `Der Test läuft seit ${dayFormat.format(new Date(`${test.since}T00:00:00Z`))}. Gezählt wird nur auf der eigenen Seite der Datei.` : '', 'general-hint'));
        return box;
    }
    origins(heading, column, rows, unknown) {
        const box = elementNode('details', '', 'download-funnel-origins'); box.append(elementNode('summary', `${heading} (${rows.length})`));
        const table = elementNode('table', '', 'statistics-table'); const head = elementNode('tr'); const body = elementNode('tbody');
        for (const text of [column, 'Kontakte', 'Bestätigt', 'Termine']) { const cell = elementNode('th', text); cell.setAttribute('scope', 'col'); head.append(cell); }
        for (const item of rows) { const line = elementNode('tr'); line.append(...[item.name || unknown, item.contacts, item.confirmed, item.booked].map(value => elementNode('td', String(value)))); body.append(line); }
        const top = elementNode('thead'); top.append(head); table.append(top, body);
        const scroll = elementNode('div', '', 'download-contacts-scroll'); scroll.append(table); box.append(scroll); return box;
    }
}
