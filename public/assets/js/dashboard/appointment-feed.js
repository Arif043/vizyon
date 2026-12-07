import { dialogs } from './action-dialog.js';

/** The secret calendar address of all bookings: create, copy, replace and delete. */
export class FeedPanel {
    constructor(owner) {
        this.owner = owner; this.get = owner.get; this.url = null; this.copying = false;
        this.get('feed-copy').addEventListener('click', () => this.copy());
        this.get('feed-renew').addEventListener('click', () => this.renew());
        this.get('feed-delete').addEventListener('click', () => this.remove());
    }
    render(data) {
        if (data.feedUrl !== this.url) this.status('');
        this.url = data.feedUrl; this.origin = data.settings.cancelLinks;
        this.get('feed-origin').hidden = this.origin; this.get('feed-field').hidden = !this.url; this.get('feed-url').value = this.url || '';
        this.get('feed-copy').hidden = this.get('feed-delete').hidden = !this.url;
        this.get('feed-renew').textContent = this.url ? 'Neue Adresse erstellen' : 'Adresse erstellen';
        this.busy(false);
    }
    status(text) { this.get('feed-status').textContent = text; this.get('feed-status').hidden = text === ''; }
    async copy() {
        if (!this.url || this.copying) return;
        this.copying = true;
        try { await navigator.clipboard.writeText(this.url); this.status('Adresse kopiert. Jetzt im Kalender unter „Per URL“ einfügen.'); }
        catch { this.get('feed-url').focus(); this.get('feed-url').select(); this.status('Kopieren nicht möglich. Die Adresse ist markiert – bitte manuell kopieren.'); }
        finally { this.copying = false; }
    }
    async renew() {
        if (this.owner.saving) return;
        if (this.url && !await dialogs.confirm('Neue Kalender-Adresse erstellen? Die bisherige funktioniert danach nicht mehr; abonnierte Kalender müssen die neue Adresse eintragen.')) return;
        await this.owner.write('/feed', {}, this.url ? 'Neue Kalender-Adresse erstellt.' : 'Kalender-Adresse erstellt.', { retry: () => this.renew() });
    }
    async remove() {
        if (!this.url || this.owner.saving) return;
        if (!await dialogs.confirm('Kalender-Abo beenden? Die Adresse funktioniert danach nicht mehr.')) return;
        await this.owner.write('/feed/delete', {}, 'Kalender-Abo beendet.', { retry: () => this.remove() });
    }
    busy(flag) {
        this.get('feed-renew').disabled = flag || !this.origin;
        this.get('feed-delete').disabled = flag;
    }
}
