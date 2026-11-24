import { elementNode } from './element-core.js';
import { CampaignTargets } from './campaign-targets.js';

export const campaignStates = { draft: 'Deaktiviert', scheduled: 'Geplant', active: 'Aktiv', expired: 'Abgelaufen' };
const keys = ['name', 'template', 'pageKeys', 'startsAt', 'endsAt', 'priority', 'delay'];
const labels = { pageKeys: 'Zielseiten' };

/** Presents fixed campaign controls separately from the existing recursive element editor. */
export class CampaignForm {
    constructor(owner) { this.owner = owner; this.get = owner.get; this.targets = new CampaignTargets(owner.get); }
    render(data, campaign) {
        const templates = Object.entries(data.templates);
        this.get('template').replaceChildren(...templates.map(([key, value]) => new Option(value.label, key)));
        if (campaign && !data.templates[campaign.template]) this.get('template').append(new Option('Vorlage nicht mehr konfiguriert', campaign.template));
        this.targets.render(data.pages, campaign?.pageKeys || []);
        for (const key of keys.filter(key => key !== 'pageKeys')) this.get(key).value = campaign?.[key] ?? (['priority', 'delay'].includes(key) ? 0 : key === 'template' ? templates[0]?.[0] || '' : '');
        for (const key of ['startsAt', 'endsAt']) this.get(key).value = campaign?.[key]?.slice(0, 19) || '';
        this.get('title').textContent = campaign?.name || 'Neue Kampagne';
        this.get('context').textContent = `Inhaltssprache ${data.locale} · Speichern übernimmt die Änderungen direkt.`;
        this.get('state').textContent = campaign ? campaignStates[campaign.status] : 'Neu';
        this.get('state').dataset.status = campaign?.status || 'new';
        const period = campaign?.publishedWindow;
        this.get('publication').textContent = !campaign ? 'Noch nicht gespeichert.' : period ? `Zeitraum (UTC): ${period.startsAt?.slice(0, 16).replace('T', ' ') || 'ab sofort'} bis ${period.endsAt?.slice(0, 16).replace('T', ' ') || 'unbegrenzt'}` : '';
        if (campaign?.templateChanged) this.get('publication').textContent += ' · Vorlage geändert oder entfernt: keine Auslieferung bis zur erneuten Freigabe.';
        this.get('template-help').textContent = campaign ? 'Die Vorlage ist nach dem Anlegen fest.' : 'Bestimmt, welche Inhaltsfelder das Popup hat.';
        this.content();
    }
    content() {
        const { data, campaign, elements } = this.owner; const template = data.templates[this.get('template').value];
        elements.render(template?.elements || {}, data.canEdit && !!template, campaign?.elements || template?.defaults || {}, data.media || []);
    }
    payload() {
        const values = { name: this.get('name').value, template: this.get('template').value, pageKeys: this.targets.value() };
        for (const key of ['startsAt', 'endsAt']) { const value = this.get(key).value; values[key] = value ? `${value}${value.length === 16 ? ':00' : ''}Z` : null; }
        for (const key of ['priority', 'delay']) values[key] = Number(this.get(key).value);
        const form = this.owner.elements.payload({ schemaHash: this.owner.data.schemaHash, values: { version: this.owner.campaign?.version || 0 } });
        form.set('payload', JSON.stringify({ ...JSON.parse(form.get('payload')), ...values })); return form;
    }
    errors(fields = {}) {
        this.owner.elements.errors(Object.fromEntries(Object.entries(fields).filter(([key]) => key.startsWith('elements'))));
        for (const key of keys) {
            const field = this.get(key); const message = fields[key] || '';
            field.setAttribute('aria-invalid', String(!!message)); this.get(`${key}-error`).textContent = message; this.get(`${key}-error`).hidden = !message;
            if (!message) continue;
            const row = elementNode('li'); const link = elementNode('a', `${field.labels?.[0]?.textContent || labels[key] || key}: ${message}`); link.href = `#campaign-${key}`;
            link.addEventListener('click', event => { event.preventDefault(); field.focus(); }); row.append(link); this.get('element-errors').append(row);
        }
    }
    access() {
        const { data, campaign, saving, elements } = this.owner; const edit = data?.canEdit && !!data.templates[this.get('template').value];
        this.get('settings').disabled = this.get('delivery').disabled = saving || !data?.canEdit;
        this.get('template').disabled = !!campaign || saving || !data?.canEdit;
        elements.access(saving); this.get('save').hidden = !edit; this.get('save').disabled = saving;
        for (const action of ['publish', 'unpublish', 'delete']) {
            this.get(action).hidden = !campaign || !data?.canEdit || (action === 'publish' && (!edit || campaign.published)) || (action === 'unpublish' && !campaign.published);
            this.get(action).disabled = saving;
        }
        this.get('publish').textContent = 'Aktivieren';
        this.get('dirty').hidden = !this.owner.dirty;
    }
}
