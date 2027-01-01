/** Sending: what waits, was sent or failed, and the addresses that are blocked. */
import { dialogs } from './action-dialog.js';
import { el, button } from './funnel-dom.js';
import { snackbar } from './snackbar.js';

const ROUTE = '/api/v1/admin/emails/sending';
const STATES = { pending: 'Wartet', sending: 'Wird gesendet', sent: 'Gesendet', failed: 'Fehlgeschlagen' };
const KINDS = { bounced: 'Unzustellbar', complained: 'Beschwerde', unsubscribed: 'Abgemeldet' };

const when = value => (value ? new Date(value).toLocaleString('de-DE', { dateStyle: 'medium', timeStyle: 'short' }) : '');

export class SendingView {
    #owner;

    constructor(owner) {
        this.#owner = owner;
        owner.get('state').addEventListener('change', () => this.load());
        owner.get('unblock').addEventListener('submit', event => {
            event.preventDefault();
            this.#unblock({ email: owner.get('unblock-address').value });
        });
    }

    async load() {
        const state = this.#owner.get('state').value;
        const data = await this.#owner.run(() => this.#owner.api.request(state ? `${ROUTE}?state=${state}` : ROUTE), () => this.load());
        if (data) this.#render(data);
    }

    #render(data) {
        const owner = this.#owner;
        const { pending, sent, failed } = data.counts;
        const options = owner.get('state').options;
        [['Alle', pending + sent + failed], ['Wartend', pending], ['Gesendet', sent], ['Fehlgeschlagen', failed]]
            .forEach(([label, count], index) => { options[index].textContent = `${label} (${count})`; });
        owner.get('outbox-empty').hidden = data.mails.length > 0;
        owner.get('outbox').replaceChildren(...data.mails.map(mail => this.#mail(mail)));
        owner.get('blocked-empty').hidden = data.suppressions.length > 0;
        owner.get('blocked').replaceChildren(...data.suppressions.map(entry => this.#blocked(entry)));
    }

    #mail(mail) {
        const entry = el('li', 'emails-row');
        const state = el('span', 'campaign-state', STATES[mail.status] ?? mail.status);
        state.dataset.status = mail.status === 'sent' ? 'active' : mail.status === 'failed' ? 'new' : 'scheduled';
        entry.append(el('strong', '', mail.subject), el('span', '', mail.recipient), state,
            el('span', 'general-hint', mail.sentAt ? `Gesendet: ${when(mail.sentAt)}` : `Angelegt: ${when(mail.createdAt)}`));
        if (mail.error) entry.append(el('span', 'field-error', `${mail.attempts} Versuche: ${mail.error}`));
        return entry;
    }

    #blocked(suppression) {
        const entry = el('li', 'emails-row');
        const name = suppression.hint || 'Adresse nicht gespeichert';
        const remove = button('Entsperren', 'button button-secondary', async () => {
            if (await dialogs.confirm(`„${name}“ von der Sperrliste nehmen?`)) await this.#unblock({ hash: suppression.hash });
        });
        remove.setAttribute('aria-label', `${name} entsperren`);
        entry.append(el('strong', '', name), el('span', '', KINDS[suppression.kind] ?? suppression.kind),
            el('span', 'general-hint', [suppression.reason, when(suppression.reportedAt)].filter(Boolean).join(' · ')), remove);
        return entry;
    }

    async #unblock(payload) {
        const owner = this.#owner;
        const note = owner.get('unblock-error');
        note.hidden = true;
        const data = await owner.run(() => owner.api.request(`${ROUTE}/unblock`, payload).catch(error => {
            note.textContent = error.fields?.email ?? '';
            note.hidden = !note.textContent;
            throw error;
        }), () => this.#unblock(payload));
        if (!data) return;
        owner.get('unblock-address').value = '';
        this.#render(data);
        owner.get('state').value = '';
        snackbar.show('Adresse entsperrt.');
    }
}
