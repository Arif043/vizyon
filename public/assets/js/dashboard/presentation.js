import { SettingsSection } from './settings-section.js';
import { LanguageChoices } from './language-choices.js';
import { attachLegendTagInfo } from './tag-info.js';

/** Uses server-owned choices for website language, timezone and display formats. */
export class Presentation extends SettingsSection {
    constructor(root, api, onPolicy = () => {}) {
        super(root, api, 'presentation', '/api/v1/admin/general/presentation');
        this.onPolicy = onPolicy;
        this.languages = new LanguageChoices(this.get('languages-options'), () => this.defaults());
        attachLegendTagInfo(this.get('languages'), 'languages', () => this.languages.value());
    }

    async read() {
        const [data, choices] = await Promise.all([this.api.request('/api/v1/general'),
            this.api.request('/api/v1/general/presentation-options')]);
        for (const [field, values] of Object.entries(choices)) {
            this.fill(field, values);
        }
        this.languages.fill(choices.language ?? {});
        return data;
    }

    fill(field, values) {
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

    render(data) {
        const presentation = data.presentation;
        const languages = presentation.languages ?? (presentation.language ? [presentation.language] : []);
        this.languages.select(languages);
        for (const field of ['language', 'timezone', 'dateFormat', 'timeFormat']) this.get(field).value = presentation[field] ?? '';
        this.defaults(presentation.language ?? '');
        this.get('empty').hidden = Object.values(presentation).some(value => Array.isArray(value) ? value.length > 0 : Boolean(value));
        if (data.routing) this.onPolicy(data.routing);
    }

    defaults(selected = this.get('language').value) {
        const values = this.languages.labels();
        this.fill('language', values);
        this.get('language').required = Object.keys(values).length > 0;
        this.get('language').value = selected in values ? selected : Object.keys(values)[0] ?? '';
    }

    payload() {
        return { ...Object.fromEntries(['language', 'timezone', 'dateFormat', 'timeFormat'].map(field => [field, this.get(field).value])),
            languages: this.languages.value() };
    }
}
