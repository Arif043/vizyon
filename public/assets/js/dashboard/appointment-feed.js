import { dialogs } from './action-dialog.js';

/** The secret calendar address of one staff member: create, copy, replace and delete. */
export class FeedPanel {
    constructor(owner) {
        this.owner = owner; this.get = owner.get; this.member = null; this.copying = false;
        this.get('feed-copy').addEventListener('click', () => this.copy());
        this.get('feed-renew').addEventListener('click', () => this.renew());
        this.get('feed-delete').addEventListener('click', () => this.remove());
    }
    render(data, member) {
        if (member?.id !== this.member?.id || member?.feedUrl !== this.member?.feedUrl) this.status('');
        this.member = member; this.origin = data.settings.cancelLinks; this.get('feed').hidden = !member;
        if (!member) return;
        const url = member.feedUrl;
        this.get('feed-origin').hidden = this.origin; this.get('feed-field').hidden = !url; this.get('feed-url').value = url || '';
        this.get('feed-copy').hidden = this.get('feed-delete').hidden = !url;
        this.get('feed-renew').textContent = url ? 'Neue Adresse erstellen' : 'Adresse erstellen';
        this.busy(false);
    }
    status(text) { this.get('feed-status').textContent = text; this.get('feed-status').hidden = text === ''; }
    async copy() {
        const url = this.member?.feedUrl; if (!url || this.copying) return;
        this.copying = true;
        try { await navigator.clipboard.writeText(url); this.status('Adresse kopiert. Jetzt im Kalender unter „Per URL“ einfügen.'); }
        catch { this.get('feed-url').focus(); this.get('feed-url').select(); this.status('Kopieren nicht möglich. Die Adresse ist markiert – bitte manuell kopieren.'); }
        finally { this.copying = false; }
    }
    async renew() {
        const member = this.member; if (!member || this.owner.saving) return;
        if (member.feedUrl && !await dialogs.confirm(`Neue Adresse für „${member.name}“ erstellen? Die bisherige funktioniert danach nicht mehr; abonnierte Kalender müssen die neue Adresse eintragen.`)) return;
        await this.owner.write(`/staff/${member.id}/feed`, {}, member.feedUrl ? 'Neue Kalender-Adresse erstellt.' : 'Kalender-Adresse erstellt.', { retry: () => this.renew() });
    }
    async remove() {
        const member = this.member; if (!member?.feedUrl || this.owner.saving) return;
        if (!await dialogs.confirm(`Kalender-Abo von „${member.name}“ beenden? Die Adresse funktioniert danach nicht mehr.`)) return;
        await this.owner.write(`/staff/${member.id}/feed/delete`, {}, 'Kalender-Abo beendet.', { retry: () => this.remove() });
    }
    busy(flag) {
        this.get('feed-renew').disabled = flag || !this.origin;
        this.get('feed-delete').disabled = flag;
    }
}
