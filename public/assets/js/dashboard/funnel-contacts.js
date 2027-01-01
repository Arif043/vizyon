import { elementNode } from './element-core.js';
import { dialogs } from './action-dialog.js';
import { snackbar } from './snackbar.js';

const reachStates = { synced: ', in Reach', pending: ', wird an Reach übertragen', rejected: ', von Reach abgelehnt' };
const dateFormat = new Intl.DateTimeFormat('de-DE', { dateStyle: 'medium', timeStyle: 'short' });

/** The contacts of all funnels or one funnel with their origin and progress: filter, pages, deletion and CSV export. */
export class ContactList {
    constructor(owner) {
        this.owner = owner; this.get = owner.get; this.offset = 0; this.generation = 0; this.funnel = '';
        this.get('filter').addEventListener('change', () => { this.offset = 0; this.load(); });
        this.get('contact-previous').addEventListener('click', () => { this.offset = Math.max(0, this.offset - this.limit); this.load(); });
        this.get('contact-next').addEventListener('click', () => { this.offset += this.limit; this.load(); });
        this.get('contact-rows').addEventListener('click', event => {
            const button = event.target.closest?.('button[data-contact]'); if (button) this.remove(Number(button.dataset.contact), button.dataset.email);
        });
    }
    /** Shows all contacts, or those of one funnel with its name and the way back. */
    open(funnel = '', title = '') {
        if (funnel !== this.funnel) { this.funnel = funnel; this.offset = 0; }
        this.get('contacts-title').textContent = funnel ? `Kontakte: ${title}` : 'Alle Kontakte';
        this.get('contacts-back').setAttribute('href', funnel ? `#funnels/${funnel}` : '#funnels');
        this.get('contacts-back-label').textContent = funnel ? 'Zurück zum Funnel' : 'Alle Funnels';
        return this.load();
    }
    /** Writes "N Kontakte" on the link of a funnel; it stays "Kontakte" when the number cannot be loaded. */
    async count(funnel, link) {
        link.textContent = 'Kontakte';
        try {
            const data = await this.owner.api.request(`/api/v1/admin/funnels/contacts?funnel=${funnel}`);
            if (typeof data?.total === 'number') link.textContent = `${data.total} ${data.total === 1 ? 'Kontakt' : 'Kontakte'}`;
        } catch { /* The list itself reports the error. */ }
    }
    query() {
        return new URLSearchParams({ status: this.get('filter').value, offset: String(this.offset), ...(this.funnel ? { funnel: this.funnel } : {}) });
    }
    async load() {
        const generation = ++this.generation; this.owner.retry = () => this.load();
        const filter = new URLSearchParams({ status: this.get('filter').value, ...(this.funnel ? { funnel: this.funnel } : {}) });
        this.get('export').href = `${this.owner.api.basePath}/api/v1/admin/funnels/contacts/export?${filter}`;
        this.owner.begin('Kontakte werden geladen …', true);
        try {
            const data = await this.owner.api.request(`/api/v1/admin/funnels/contacts?${this.query()}`);
            if (generation === this.generation) { this.owner.finish(); this.render(data); }
        } catch (error) {
            if (generation === this.generation) { this.owner.finish(); this.get('contact-table').hidden = true; this.owner.error(error); }
        }
    }
    render(data) {
        this.limit = data.limit; const contacts = data.contacts;
        this.get('contact-count').textContent = `${data.total} ${data.total === 1 ? 'Kontakt' : 'Kontakte'}`;
        this.get('contact-empty').hidden = contacts.length > 0; this.get('contact-table').hidden = contacts.length === 0;
        this.get('export').hidden = data.total === 0;
        this.reach = data.reach === true; this.get('contact-rows').replaceChildren(...contacts.map(contact => this.row(contact)));
        const pages = Math.ceil(data.total / data.limit); this.get('contact-pages').hidden = pages <= 1;
        this.get('contact-page').textContent = `Seite ${Math.floor(data.offset / data.limit) + 1} von ${Math.max(pages, 1)}`;
        this.get('contact-previous').disabled = data.offset === 0; this.get('contact-next').disabled = data.offset + data.limit >= data.total;
    }
    row(contact) {
        const row = elementNode('tr');
        const status = elementNode('span', contact.confirmed ? 'Bestätigt' : 'Unbestätigt', 'campaign-state'); status.dataset.status = contact.confirmed ? 'active' : 'scheduled';
        const sent = contact.series?.sent > 0 ? `, ${contact.series.sent} Follow-up-${contact.series.sent === 1 ? 'E-Mail' : 'E-Mails'}` : '';
        const newsletter = contact.unsubscribedAt ? `Abgemeldet${sent}` : contact.newsletter ? `Ja${this.reach ? reachStates[contact.reach] ?? '' : ''}${sent}` : contact.newsletterRequested ? 'Nach Bestätigung' : 'Nein';
        const origin = [contact.source, contact.campaign, contact.entryPath].filter(Boolean).join(' · ') || '–';
        const remove = elementNode('button', 'Löschen', 'button button-quiet'); remove.type = 'button';
        remove.dataset.contact = String(contact.id); remove.dataset.email = contact.email; remove.setAttribute('aria-label', `Kontakt ${contact.email} löschen`);
        const cells = [elementNode('td', contact.email), elementNode('td', contact.funnelTitle + (contact.funnelId ? '' : ' (gelöscht)')), elementNode('td'),
            elementNode('td', newsletter), elementNode('td', dateFormat.format(new Date(contact.requestedAt))), elementNode('td', origin, 'funnel-contact-origin'), elementNode('td')];
        cells[2].append(status); if (contact.bookedAt) cells[2].append(this.chip('Termin gebucht')); else if (contact.nextStepAt) cells[2].append(this.chip('Weitergeklickt'));
        cells[6].append(remove); row.append(...cells); return row;
    }
    chip(text) { const chip = elementNode('span', text, 'campaign-state'); chip.dataset.status = 'active'; return chip;
    }
    async remove(id, email) {
        if (!await dialogs.confirm(`Kontakt ${email} endgültig löschen? Das lässt sich nicht rückgängig machen.`)) return;
        this.owner.begin('Kontakt wird gelöscht …', true);
        try {
            await this.owner.api.request(`/api/v1/admin/funnels/contacts/${id}/delete`, {});
            this.owner.finish(); snackbar.show('Kontakt gelöscht.'); await this.load();
        } catch (error) {
            if (error.code === 'invalid_csrf_token') await this.owner.api.session().catch(() => {});
            this.owner.finish(); this.owner.retry = () => this.remove(id, email); this.owner.error(error);
        }
    }
}
