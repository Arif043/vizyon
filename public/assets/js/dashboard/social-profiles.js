import { SettingsSection } from './settings-section.js';
import { dialogs } from './action-dialog.js';
import { platformName, profileHost } from './social-platforms.js';
import { attachListTagInfo } from './tag-info.js';

const LIMIT = 20;

/** Edits an ordered profile list without navigating or touching SEO values. */
export class SocialProfiles extends SettingsSection {
    constructor(root, api, template) {
        super(root, api, 'social', '/api/v1/admin/general/social-profiles');
        this.template = template;
        this.sequence = 0;
        this.get('add').addEventListener('click', () => this.add());
        this.get('list').addEventListener('click', event => this.action(event));
        this.get('list').addEventListener('input', event => this.edited(event));
        this.get('list').addEventListener('change', event => { if (event.target.dataset.input === 'visible') this.edited(event); });
        attachListTagInfo(this.get('list'), 'Profile', 'social', () => this.payload().profiles.filter(item => item.visible && item.url.trim()).map(item => item.url.trim()));
    }

    /** Editors need hidden profiles too; the public read only lists visible ones. */
    async read() { return this.api.request('/api/v1/admin/general/social-profiles'); }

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
        row.querySelector('[data-input="label"]').dataset.edited = profile.label ? 'true' : '';
        const visible = row.querySelector('[data-input="visible"]');
        visible.id = `social-row-${++this.sequence}-visible`;
        visible.checked = profile.visible !== false;
        this.get('list').append(row);
        this.describe(row);
        return row;
    }

    add() {
        if (!this.admin || this.busy || !this.loaded || this.get('list').children.length >= LIMIT) return;
        const row = this.append({});
        this.changed();
        row.querySelector('input').focus();
    }

    /** Suggests the platform name from the URL until the editor types an own name. */
    edited(event) {
        const row = event.target.closest('.social-row');
        if (!row) return;
        const name = row.querySelector('[data-input="label"]');
        if (event.target.dataset.input === 'label') name.dataset.edited = name.value === '' ? '' : 'true';
        const suggestion = platformName(row.querySelector('[data-input="url"]').value);
        if (event.target.dataset.input === 'url' && suggestion && !name.dataset.edited) name.value = suggestion;
        this.describe(row);
    }

    /** Row heading: name (or platform), host and initial badge, so collapsed scanning works. */
    describe(row) {
        const url = row.querySelector('[data-input="url"]').value;
        const title = row.querySelector('[data-input="label"]').value.trim() || platformName(url) || 'Neues Profil';
        row.querySelector('[data-title]').textContent = title;
        row.querySelector('[data-host]').textContent = profileHost(url);
        row.querySelector('[data-badge]').textContent = title.slice(0, 1).toUpperCase();
        const hidden = !row.querySelector('[data-input="visible"]').checked;
        row.querySelector('[data-hidden-chip]').hidden = !hidden;
        row.dataset.hidden = hidden ? 'true' : 'false';
    }

    async action(event) {
        const button = event.target.closest('[data-action]');
        if (!button || !this.admin || this.busy) return;
        const row = button.closest('.social-row');
        const list = this.get('list');
        if (button.dataset.action === 'up' && row.previousElementSibling) list.insertBefore(row, row.previousElementSibling);
        if (button.dataset.action === 'down' && row.nextElementSibling) list.insertBefore(row.nextElementSibling, row);
        if (button.dataset.action === 'remove' && !await this.remove(row)) return;
        this.changed();
        if (button.dataset.action !== 'remove') (button.disabled ? row.querySelector('input') : button).focus(); // repeated moves stay on the button
    }

    async remove(row) {
        if (!await dialogs.confirm('Dieses Profil entfernen? Erst Speichern übernimmt die Änderung.') || !this.admin || this.busy) return false;
        const next = row.nextElementSibling || row.previousElementSibling;
        row.remove();
        (next?.querySelector('input') || this.get('add')).focus();
        return true;
    }

    changed() {
        this.clearErrors();
        this.get('success').hidden = true;
        this.update();
    }

    update() {
        const rows = [...this.get('list').children];
        this.get('empty').hidden = rows.length !== 0;
        this.get('add').disabled = rows.length >= LIMIT;
        this.get('count').textContent = rows.length === 0 ? '' : `${rows.length} von maximal ${LIMIT} Profilen`;
        rows.forEach((row, index) => {
            for (const key of ['label', 'url']) row.querySelector(`[data-input="${key}"]`).dataset.field = `profiles.${index}.${key}`;
            row.querySelector('[data-action="up"]').disabled = index === 0;
            row.querySelector('[data-action="down"]').disabled = index === rows.length - 1;
        });
    }

    payload() {
        return { profiles: [...this.get('list').children].map(row => ({ id: row.dataset.id || null,
            label: row.querySelector('[data-input="label"]').value, url: row.querySelector('[data-input="url"]').value,
            visible: row.querySelector('[data-input="visible"]').checked })) };
    }
}
