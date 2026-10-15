/** Renders aggregate statistics with explicit loading, error, empty and success states. */
export class Statistics {
    constructor(root, api) {
        this.root = root; this.api = api; this.generation = 0;
        this.get = name => root.querySelector(`#statistics-${name}`);
        const end = new Date(); const start = new Date(end); start.setUTCDate(start.getUTCDate() - 29);
        this.get('from').value = start.toISOString().slice(0, 10); this.get('to').value = end.toISOString().slice(0, 10);
        this.get('from').max = this.get('to').max = end.toISOString().slice(0, 10);
        this.get('filter').addEventListener('submit', event => { event.preventDefault(); this.load(); });
        this.get('retry').addEventListener('click', () => this.load());
    }
    reset() {
        ++this.generation; this.get('results').hidden = this.get('success').hidden = this.get('error').hidden = this.get('empty').hidden = true;
        this.finish();
    }
    async load() {
        const generation = ++this.generation;
        const query = new URLSearchParams({ from: this.get('from').value, to: this.get('to').value });
        for (const state of ['error', 'empty', 'success', 'results']) this.get(state).hidden = true;
        this.get('loading').hidden = false; this.root.setAttribute('aria-busy', 'true'); this.access(true);
        try {
            const data = await this.api.request('/api/v1/admin/statistics?' + query);
            if (generation !== this.generation) return;
            this.render(data);
        } catch (error) {
            if (generation !== this.generation) return;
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
        this.rows('pages', data.pages.map(page => [page.path, this.number(page.pageViews), this.number(page.visits), this.duration(Number(page.averageMs) / 1000), this.number(page.scrollDepth) + ' %']));
        this.rows('daily', data.daily.map(day => [day.day, this.number(day.pageViews), this.number(day.visits)]));
        this.get('success').textContent = `Zeitraum: ${data.from} bis ${data.to} (UTC). Statistik aktualisiert.`;
        this.get('success').hidden = false;
    }
    rows(name, rows) {
        this.get(name).replaceChildren();
        for (const values of rows) {
            const row = document.createElement('tr');
            for (const value of values) { const cell = document.createElement('td'); cell.textContent = value; row.append(cell); }
            this.get(name).append(row);
        }
    }
    number(value) { return new Intl.NumberFormat('de-DE', { maximumFractionDigits: 2 }).format(Number(value)); }
    duration(value) {
        const seconds = Math.round(Number(value));
        return seconds < 60 ? `${seconds} s` : `${Math.floor(seconds / 60)} min ${seconds % 60} s`;
    }
    access(busy) { for (const name of ['from', 'to', 'apply', 'retry']) this.get(name).disabled = busy; }
    finish() { this.get('loading').hidden = true; this.root.setAttribute('aria-busy', 'false'); this.access(false); }
}
