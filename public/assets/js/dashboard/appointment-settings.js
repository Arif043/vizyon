import { elementNode } from './element-core.js';
import { fieldErrors, numberValue } from './appointment-fields.js';

const keys = ['cancelHours', 'reminderHours', 'retentionMonths', 'openPerEmail'];

/** The settings tab: editable booking rules and the read-only e-mail sender from the .env. */
export class SettingsEditor {
    constructor(owner) {
        this.owner = owner; this.get = owner.get; this.dirty = false;
        this.get('settings-form').addEventListener('submit', event => { event.preventDefault(); this.save(); });
        this.get('settings-form').addEventListener('input', () => { this.dirty = true; this.get('settings-dirty').hidden = false; });
    }
    render(data) {
        this.version = data.settings.version;
        if (!this.dirty) {
            for (const key of keys) this.get(`settings-${key}`).value = String(data.settings[key]);
            this.get('settings-dirty').hidden = true; fieldErrors(this.get, 'settings', keys);
        }
        this.sender(data.settings);
    }
    sender({ sender, mailConfigured, cancelLinks }) {
        const facts = [['Absender', sender ? `${sender.name ? sender.name + ' ' : ''}<${sender.email}>` : 'Nicht eingerichtet (MAIL_FROM fehlt)'],
            ['Versand', mailConfigured ? 'SMTP ist eingerichtet.' : 'Nicht eingerichtet: E-Mails warten in der Ausgangsliste.'],
            ['Absagelinks', cancelLinks ? 'Werden mitgeschickt.' : 'Fehlen: WEBSITE_ORIGIN ist nicht gesetzt.']];
        this.get('sender').replaceChildren(...facts.flatMap(([label, value]) => [elementNode('dt', label), elementNode('dd', value)]));
    }
    save() {
        if (this.owner.saving) return;
        const payload = { version: this.version };
        for (const key of keys) payload[key] = numberValue(this.get(`settings-${key}`));
        return this.owner.write('/settings', payload, 'Einstellungen gespeichert.', { retry: () => this.save(), done: () => { this.dirty = false; },
            fields: fields => fieldErrors(this.get, 'settings', keys, fields), describe: key => this.get(`settings-${key}`)?.labels?.[0]?.textContent || '' });
    }
    busy(flag) { this.get('settings-fields').disabled = this.get('settings-save').disabled = flag; }
}
