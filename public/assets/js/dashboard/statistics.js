import { showLoading, hideLoading } from './loading-notice.js';
/** Renders aggregate statistics with explicit loading, error, empty and success states; `appointments` adds booking metrics for the same days. */
export class Statistics {
    constructor(root, api, appointments = null) {
        this.root = root; this.api = api; this.generation = 0; this.appointments = appointments;
        this.get = name => root.querySelector(`#statistics-${name}`);
        const end = new Date(); const start = new Date(end); start.setUTCDate(start.getUTCDate() - 29);
        this.get('from').value = start.toISOString().slice(0, 10); this.get('to').value = end.toISOString().slice(0, 10);
        this.get('from').max = this.get('to').max = end.toISOString().slice(0, 10);
        this.get('filter').addEventListener('submit', event => { event.preventDefault(); this.load(); });
        this.get('retry').addEventListener('click', () => this.load());
    }
    reset() {
        ++this.generation; this.get('results').hidden = this.get('success').hidden = this.get('error').hidden = this.get('empty').hidden = true; this.appointments?.reset();
        this.finish();
    }
    async load() {
        const generation = ++this.generation;
        const query = new URLSearchParams({ from: this.get('from').value, to: this.get('to').value }); const bookings = this.appointments?.load(query.toString());
        // Keeps the last results on screen while they refresh; the notice shows only for a slow load.
        for (const state of ['error', 'success']) this.get(state).hidden = true;
        showLoading(this.get('loading')); this.root.setAttribute('aria-busy', 'true'); this.access(true);
        try {
            const [data] = await Promise.all([this.api.request('/api/v1/admin/statistics?' + query), bookings]);
            if (generation !== this.generation) return;
            this.render(data);
        } catch (error) {
            if (generation !== this.generation) return;
            this.get('results').hidden = this.get('empty').hidden = true;
            this.get('error-message').textContent = error.message; this.get('error').hidden = false; this.get('error').focus();
        } finally { if (generation === this.generation) this.finish(); }
    }
    render(data) {
        this.get('empty').hidden = data.summary.pageViews !== 0;
        this.get('results').hidden = data.summary.pageViews === 0;
        for (const [name, value] of Object.entries(data.summary)) {
            this.get(name).textContent = name.endsWith('Seconds') ? this.duration(value)
                : this.number(value) + (name === 'scrollDepth' ? ' %' : '');
        }
        this.rows('pages', data.pages.map(page => [page.path, this.number(page.pageViews), this.number(page.visits), this.duration(Number(page.averageMs) / 1000), this.number(page.scrollDepth) + ' %']), ['Aufrufe', 'Besuche', 'Ø Zeit', 'Ø Scrolltiefe']);
        this.rows('daily', data.daily.map(day => [day.day, this.number(day.pageViews), this.number(day.visits)]), ['Seitenaufrufe', 'Besuche']);
        this.get('success').textContent = `Zeitraum: ${data.from} bis ${data.to} (UTC). Statistik aktualisiert.`;
        this.get('success').hidden = false;
    }
    rows(name, rows, labels) {
        this.get(name).replaceChildren();
        this.get(`${name}-mobile`).replaceChildren();
        for (const values of rows) {
            const row = document.createElement('tr');
            for (const value of values) { const cell = document.createElement('td'); cell.textContent = value; row.append(cell); }
            this.get(name).append(row);
            this.get(`${name}-mobile`).append(this.mobileRow(values, labels));
        }
    }
    mobileRow([title, ...values], labels) {
        const item = document.createElement('li'); const heading = document.createElement('h3');
        heading.textContent = title; item.append(heading);
        const metrics = document.createElement('dl');
        values.forEach((value, index) => {
            const group = document.createElement('div'); const label = document.createElement('dt');
            const result = document.createElement('dd');
            label.textContent = labels[index]; result.textContent = value;
            group.append(label, result); metrics.append(group);
        });
        item.append(metrics); return item;
    }
    number(value) { return new Intl.NumberFormat('de-DE', { maximumFractionDigits: 2 }).format(Number(value)); }
    duration(value) {
        const seconds = Math.round(Number(value));
        return seconds < 60 ? `${seconds} s` : `${Math.floor(seconds / 60)} min ${seconds % 60} s`;
    }
    access(busy) { for (const name of ['from', 'to', 'apply', 'retry']) this.get(name).disabled = busy; }
    finish() { hideLoading(this.get('loading')); this.root.setAttribute('aria-busy', 'false'); this.access(false); }
}
