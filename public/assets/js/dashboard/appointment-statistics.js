import { showLoading, hideLoading } from './loading-notice.js';
import { elementNode } from './element-core.js';

const metrics = [['total', 'Buchungen'], ['held', 'Wahrgenommen'], ['upcoming', 'Noch anstehend'], ['noShow', 'Nicht erschienen'], ['noShowRate', 'Quote nicht erschienen'],
    ['cancelledByCustomer', 'Vom Besucher abgesagt'], ['cancelledByStaff', 'Von uns abgesagt'], ['cancellationRate', 'Absagequote']];
const columns = ['total', 'held', 'noShow', 'cancelledByCustomer', 'cancelledByStaff', 'noShowRate'];
const labels = Object.fromEntries(metrics);

/** Booking metrics inside the statistics area, with their own loading, error, empty and success states; only when appointments are enabled. */
export class AppointmentStatistics {
    constructor(root, api, enabled) {
        this.root = root; this.api = api; this.enabled = enabled; this.generation = 0; this.query = null;
        this.get = name => root.querySelector(`#appointment-statistics-${name}`);
        this.get('retry').addEventListener('click', () => this.load(this.query));
    }
    reset() { ++this.generation; this.root.hidden = true; }
    async load(query) {
        const generation = ++this.generation; this.query = query; this.root.hidden = !this.enabled();
        if (this.root.hidden) return;
        this.get('error').hidden = true; showLoading(this.get('loading')); this.root.setAttribute('aria-busy', 'true');
        try {
            const data = await this.api.request('/api/v1/admin/appointments/bookings/metrics?' + query);
            if (generation === this.generation) this.render(data);
        } catch (error) {
            if (generation !== this.generation) return;
            this.get('empty').hidden = this.get('results').hidden = true; this.get('error-message').textContent = error.message; this.get('error').hidden = false;
        } finally { if (generation === this.generation) { hideLoading(this.get('loading')); this.root.setAttribute('aria-busy', 'false'); } }
    }
    render(data) {
        this.get('empty').hidden = data.summary.total !== 0; this.get('results').hidden = data.summary.total === 0;
        this.get('zone').textContent = `Gezählt nach Termintag (${data.from} bis ${data.to}, Zeitzone ${data.timezone}). Anonymisierte Buchungen zählen mit.`;
        this.get('metrics').replaceChildren(...metrics.map(([key, label]) => {
            const group = elementNode('div'); group.append(elementNode('dt', label), elementNode('dd', this.value(key, data.summary[key]))); return group;
        }));
        this.get('types').replaceChildren(...data.types.map(type => {
            const row = elementNode('tr'); const name = elementNode('th', type.name); name.setAttribute('scope', 'row');
            row.append(name, ...columns.map(key => elementNode('td', this.value(key, type[key])))); return row;
        }));
        this.get('types-mobile').replaceChildren(...data.types.map(type => {
            const item = elementNode('li'); const list = elementNode('dl');
            list.append(...columns.map(key => { const group = elementNode('div'); group.append(elementNode('dt', labels[key]), elementNode('dd', this.value(key, type[key]))); return group; }));
            item.append(elementNode('h3', type.name), list); return item;
        }));
    }
    value(key, value) { return new Intl.NumberFormat('de-DE', { maximumFractionDigits: 1 }).format(Number(value)) + (key.endsWith('Rate') ? ' %' : ''); }
}
