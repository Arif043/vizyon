import { SettingsSection } from './settings-section.js';

/** Uses server-owned choices for website language, timezone and display formats. */
export class Presentation extends SettingsSection {
    constructor(root, api) {
        super(root, api, 'presentation', '/api/v1/admin/general/presentation');
    }

    async read() {
        const [data, choices] = await Promise.all([this.api.request('/api/v1/general'),
            this.api.request('/api/v1/general/presentation-options')]);
        for (const [field, values] of Object.entries(choices)) {
            const select = this.get(field);
            const empty = document.createElement('option');
            empty.value = '';
            empty.textContent = 'Nicht festgelegt';
            select.replaceChildren(empty);
            for (const [value, label] of Object.entries(values)) {
                const option = document.createElement('option');
                option.value = value;
                option.textContent = label;
                select.append(option);
            }
        }
        return data;
    }

    render(data) {
        for (const [field, value] of Object.entries(data.presentation)) this.get(field).value = value ?? '';
        this.get('empty').hidden = Object.values(data.presentation).some(Boolean);
    }

    payload() {
        return Object.fromEntries(['language', 'timezone', 'dateFormat', 'timeFormat'].map(field => [field, this.get(field).value]));
    }
}
