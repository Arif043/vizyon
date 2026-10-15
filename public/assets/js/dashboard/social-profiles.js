import { SettingsSection } from './settings-section.js';
import { dialogs } from './action-dialog.js';

/** Edits an ordered profile list without navigating or touching SEO values. */
export class SocialProfiles extends SettingsSection {
    constructor(root, api, template) {
        super(root, api, 'social', '/api/v1/admin/general/social-profiles');
        this.template = template;
        this.sequence = 0;
        this.get('add').addEventListener('click', () => this.add());
        this.get('list').addEventListener('click', event => this.action(event));
    }

    render(data) {
        this.get('list').replaceChildren();
        for (const profile of data.socialProfiles) this.append(profile);
        this.update();
    }

    append(profile) {
        const row = this.template.content.firstElementChild.cloneNode(true);
        row.dataset.id = profile.id || '';
        for (const key of ['label', 'url']) {
            const id = `social-row-${++this.sequence}-${key}`;
            const input = row.querySelector(`[data-input="${key}"]`);
            input.id = id;
            input.value = profile[key] || '';
            input.setAttribute('aria-describedby', `${id}-error`);
            row.querySelector(`[data-label="${key}"]`).htmlFor = id;
            row.querySelector(`[data-error="${key}"]`).id = `${id}-error`;
        }
        this.get('list').append(row);
        return row;
    }

    add() {
        if (!this.admin || this.busy || !this.loaded || this.get('list').children.length >= 20) return;
        const row = this.append({});
        this.changed();
        row.querySelector('input').focus();
    }

    async action(event) {
        const button = event.target.closest('[data-action]');
        if (!button || !this.admin || this.busy) return;
        const row = button.closest('.social-row');
        const list = this.get('list');
        if (button.dataset.action === 'up' && row.previousElementSibling) list.insertBefore(row, row.previousElementSibling);
        if (button.dataset.action === 'down' && row.nextElementSibling) list.insertBefore(row.nextElementSibling, row);
        if (button.dataset.action === 'remove') {
            if (!await dialogs.confirm('Dieses Profil aus dem Entwurf entfernen? Erst Speichern übernimmt die Änderung.') || !this.admin || this.busy) return;
            const next = row.nextElementSibling || row.previousElementSibling;
            row.remove();
            (next?.querySelector('input') || this.get('add')).focus();
        } else row.querySelector('input').focus();
        this.changed();
    }

    changed() {
        this.clearErrors();
        this.get('success').hidden = true;
        this.update();
    }

    update() {
        const rows = [...this.get('list').children];
        this.get('empty').hidden = rows.length !== 0;
        this.get('add').disabled = rows.length >= 20;
        rows.forEach((row, index) => {
            for (const key of ['label', 'url']) row.querySelector(`[data-input="${key}"]`).dataset.field = `profiles.${index}.${key}`;
            row.querySelector('[data-action="up"]').disabled = index === 0;
            row.querySelector('[data-action="down"]').disabled = index === rows.length - 1;
        });
    }

    payload() {
        return { profiles: [...this.get('list').children].map(row => ({ id: row.dataset.id || null,
            label: row.querySelector('[data-input="label"]').value, url: row.querySelector('[data-input="url"]').value })) };
    }
}
