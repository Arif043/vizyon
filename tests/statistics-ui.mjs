import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { fixture } from './Feature/Content/ui-fixture.mjs';

const base = new URL('../public/assets/js/', import.meta.url);
async function inline(file) {
    const url = new URL(file, base); let source = await readFile(url, 'utf8');
    for (const match of [...source.matchAll(/from '(\.{1,2}\/[^']+)'/g)]) source = source.replace(`'${match[1]}'`, JSON.stringify(await inline(new URL(match[1], url))));
    return `data:text/javascript;base64,${Buffer.from(source).toString('base64')}`;
}
const { Statistics } = await import(await inline('dashboard/statistics.js'));
// The same inlined source resolves to the instance statistics.js uses.
const { loading } = await import(await inline('dashboard/loading-notice.js')); loading.delay = 0;
const { PageTracker } = await import(await inline('statistics/tracker.js'));
const { ActiveClock, VisitSession, scrollDepth } = await import(await inline('statistics/measurement.js'));
const report = () => ({ from: '2026-10-01', to: '2026-10-15', summary: { pageViews: 3, visits: 2, pagesPerVisit: 1.5,
    averageVisitSeconds: 105, averagePageSeconds: 70, scrollDepth: 73.3 },
    pages: [{ path: '<literal>', pageViews: 3, visits: 2, averageMs: 70000, scrollDepth: 73.3 }], daily: [{ day: '2026-10-15', pageViews: 3, visits: 2 }] });

test('statistics path columns retain a readable minimum width and headings never split into letters', async () => {
    const css = await readFile(new URL('../resources/css/statistics.css', import.meta.url), 'utf8');
    assert.match(css, /\.statistics-table th:first-child,\s*\.statistics-table td:first-child\s*\{[^}]*min-width:\s*16ch/);
    assert.match(css, /\.statistics-table th\s*\{[^}]*white-space:\s*nowrap/);
    assert.match(css, /\.statistics-table-scroll\s*\{[^}]*overflow-x:\s*auto/);
});

test('statistics uses mobile lists and only shows tables from tablet width', async () => {
    const css = await readFile(new URL('../resources/css/statistics.css', import.meta.url), 'utf8');
    const template = await readFile(new URL('../templates/dashboard/statistics.php', import.meta.url), 'utf8');
    assert.match(css, /\.statistics-desktop\s*\{\s*display:\s*none/);
    assert.match(css, /@media \(min-width: 48rem\)[\s\S]*\.statistics-desktop\s*\{\s*display:\s*block/);
    assert.match(css, /@media \(min-width: 48rem\)[\s\S]*\.statistics-mobile-list\s*\{\s*display:\s*none/);
    assert.match(css, /\.statistics-mobile-list dl\s*\{[^}]*repeat\(2, minmax\(0, 1fr\)\)/);
    for (const name of ['pages', 'daily']) assert.match(template, new RegExp(`<ul id="statistics-${name}-mobile"`));
});

test('mobile statistics safely renders all labeled metrics and replaces stale entries', async () => {
    const { root, nodes } = fixture(); let requests = 0;
    const ui = new Statistics(root, { request: async () => { requests++; return report(); } });
    await ui.load(); assert.equal(requests, 1);
    const page = nodes['statistics-pages-mobile'].children[0];
    assert.equal(page.tagName, 'LI'); assert.equal(page.children[0].textContent, '<literal>');
    assert.deepEqual(page.children[1].children.map(group => group.children.map(cell => cell.textContent)),
        [['Aufrufe', '3'], ['Besuche', '2'], ['Ø Zeit', '1 min 10 s'], ['Ø Scrolltiefe', '73,3 %']]);
    const day = nodes['statistics-daily-mobile'].children[0];
    assert.equal(day.children[0].textContent, '2026-10-15');
    assert.deepEqual(day.children[1].children.map(group => group.children.map(cell => cell.textContent)), [['Seitenaufrufe', '3'], ['Besuche', '2']]);
    ui.render({ ...report(), pages: [], daily: [] });
    assert.equal(nodes['statistics-pages-mobile'].children.length, 0);
    assert.equal(nodes['statistics-daily-mobile'].children.length, 0);
});

test('statistics dashboard exposes loading, success, empty and retry and safely renders paths', async () => {
    const { root, nodes } = fixture(); let finish;
    const api = { request: () => new Promise(resolve => { finish = resolve; }) }; const ui = new Statistics(root, api);
    const pending = ui.load(); assert.equal(nodes['statistics-loading'].hidden, false); assert.equal(nodes['statistics-apply'].disabled, true);
    finish(report()); await pending;
    assert.equal(nodes['statistics-results'].hidden, false); assert.equal(nodes['statistics-success'].hidden, false);
    assert.equal(nodes['statistics-pages'].children[0].children[0].textContent, '<literal>');
    assert.equal(nodes['statistics-averagePageSeconds'].textContent, '1 min 10 s');
    assert.equal(nodes['statistics-scrollDepth'].textContent, '73,3 %');
    api.request = async () => { throw new Error('Verbindung fehlt'); }; await ui.load();
    assert.equal(nodes['statistics-error'].hidden, false); assert.equal(nodes['statistics-results'].hidden, true);
    api.request = async () => ({ ...report(), summary: { ...report().summary, pageViews: 0 }, pages: [], daily: [] });
    await nodes['statistics-retry'].events.click();
    assert.equal(nodes['statistics-empty'].hidden, false); assert.equal(nodes['statistics-apply'].disabled, false);
});

test('statistics resets private results on logout and late requests cannot resurrect them', async () => {
    const { root, nodes } = fixture(); let finish;
    const ui = new Statistics(root, { request: () => new Promise(resolve => { finish = resolve; }) });
    const pending = ui.load(); ui.reset(); finish(report()); await pending;
    assert.equal(nodes['statistics-results'].hidden, true); assert.equal(nodes['statistics-success'].hidden, true);
    assert.equal(root.attributes['aria-busy'], 'false');
});

test('visible active time stops at inactivity and never counts hidden tabs', () => {
    let now = 0; const clock = new ActiveClock(() => now);
    now = 10000; assert.equal(clock.tick(), 10000);
    clock.visibility(false); now = 50000; assert.equal(clock.tick(), 10000);
    clock.visibility(true); now = 60000; assert.equal(clock.tick(), 20000);
    now = 180000; assert.equal(clock.tick(), 20000);
    clock.activity(); now += 5000; assert.equal(clock.tick(), 25000);
    clock.visibility(false); now += 300000; clock.visibility(true);
    assert.equal(clock.tick(), 25000);
});

test('visits survive navigation in a tab, rotate after inactivity and tolerate blocked storage', () => {
    let now = 0; let id = 0; const values = new Map();
    const session = new VisitSession({ getItem: key => values.get(key), setItem: (key, value) => values.set(key, value), removeItem: key => values.delete(key) }, 'visit', () => now, () => (++id).toString().padStart(32, '0'));
    const first = session.touch(); now = 10000; assert.equal(session.touch(), first);
    now += 1800000; assert.notEqual(session.touch(), first); session.clear(); assert.equal(values.size, 0);
    const blocked = new VisitSession({ getItem() { throw new Error(); }, setItem() { throw new Error(); } }, 'visit', () => now, () => 'a'.repeat(32));
    assert.equal(blocked.touch(), 'a'.repeat(32)); assert.equal(blocked.touch(), 'a'.repeat(32));
    assert.equal(scrollDepth(0, 600, 3000), 20); assert.equal(scrollDepth(1200, 600, 3000), 60);
    assert.equal(scrollDepth(2400, 600, 3000), 100); assert.equal(scrollDepth(0, 600, 200), 100);
});

function trackerFixture(privacy = {}) {
    const state = fixture(); const original = state.root.querySelector;
    state.root.querySelector = selector => original('#tracker-' + /"([^"]+)"/.exec(selector)[1]);
    state.root.dataset.endpoint = '/api/v1/statistics/collect'; state.root.dataset.token = 'signed-token';
    const storage = new Map(); const events = {}; let now = 0; const requests = [];
    const environment = { navigator: { ...privacy }, document: { visibilityState: 'visible', documentElement: { scrollHeight: 3000 },
        addEventListener: (name, callback) => { events[name] = callback; } }, sessionStorage: {
        getItem: key => storage.get(key), setItem: (key, value) => storage.set(key, value), removeItem: key => storage.delete(key),
    }, performance: { now: () => now }, innerHeight: 600, scrollY: 0,
        addEventListener: (name, callback) => { events[name] = callback; }, setInterval: callback => { events.timer = callback; return 1; }, clearInterval() {},
        setTimeout, clearTimeout, fetch: async (url, options) => { requests.push({ url, ...options }); return { ok: true }; } };
    return { ...state, ui: new PageTracker(state.root, environment), environment, storage, requests, events, now: value => { now = value; } };
}

test('tracking sends nothing before consent, honors privacy signals and stops after withdrawal', async () => {
    const { ui, environment, requests, storage } = trackerFixture();
    assert.equal(requests.length, 0); assert.equal(storage.size, 0);
    ui.consent(true); await Promise.resolve();
    assert.equal(requests.length, 1); assert.equal(requests[0].credentials, 'omit');
    const payload = JSON.parse(requests[0].body); assert.match(payload.visitId, /^[a-f0-9]{32}$/); assert.equal(payload.scrollDepth, 20);
    ui.consent(false); environment.scrollY = 2000; await ui.send();
    assert.equal(requests.length, 1); assert.equal([...storage.keys()].some(key => key.endsWith(':visit')), false);
    const blocked = trackerFixture({ globalPrivacyControl: true }); blocked.ui.consent(true);
    assert.equal(blocked.requests.length, 0); assert.equal(blocked.ui.get('consent').disabled, true);
});

test('tracking exposes failed transport and retry while cumulative lifecycle payloads stay stable', async () => {
    const { ui, environment, now, events } = trackerFixture(); let finish;
    environment.fetch = () => new Promise(resolve => { finish = resolve; });
    ui.consent(true); finish({ ok: false }); await Promise.resolve(); await Promise.resolve();
    assert.equal(ui.get('error').hidden, false);
    const payloads = []; environment.fetch = async (url, options) => { payloads.push(JSON.parse(options.body)); return { ok: true }; };
    now(15000); await ui.send(); assert.equal(ui.get('error').hidden, true);
    const view = payloads[0].viewId;
    environment.navigator.sendBeacon = (url, blob) => { payloads.push(blob); return true; };
    now(18000); environment.document.visibilityState = 'hidden'; events.visibilitychange();
    const beacon = JSON.parse(await payloads[1].text()); assert.equal(beacon.viewId, view); assert.equal(beacon.activeMs, 18000);
    now(90000); assert.equal(ui.payload().activeMs, 18000); ui.consent(false);
});

test('statistics templates expose semantic metrics, labeled dates and explicit consent without inline styles', async () => {
    const dashboard = await readFile(new URL('../templates/dashboard/statistics.php', import.meta.url), 'utf8');
    const visitor = await readFile(new URL('../templates/website/statistics.php', import.meta.url), 'utf8');
    assert.match(dashboard, /<dl class="statistics-metrics">/); assert.match(dashboard, /statistics-empty/);
    assert.match(dashboard, /label for="statistics-from"/); assert.match(visitor, /type="checkbox" data-statistics="consent"/);
    assert.doesNotMatch(dashboard + visitor, /style=|innerHTML/);
});

test('booking metrics follow the statistics period only when appointments are enabled', async () => {
    const { AppointmentStatistics } = await import(await inline('dashboard/appointment-statistics.js'));
    const paths = []; let enabled = false;
    const { root, api } = fixture(async path => { paths.push(path); return { from: '2026-10-01', to: '2026-10-15', timezone: 'Europe/Berlin',
        summary: { total: 4, held: 2, upcoming: 0, noShow: 1, cancelledByCustomer: 1, cancelledByStaff: 0, noShowRate: 33.3, cancellationRate: 25 },
        types: [{ name: 'Erstgespräch', total: 4, held: 2, upcoming: 0, noShow: 1, cancelledByCustomer: 1, cancelledByStaff: 0, noShowRate: 33.3, cancellationRate: 25 }] }; });
    const get = name => root.querySelector(`#appointment-statistics-${name}`);
    const metrics = new AppointmentStatistics(root, api, () => enabled);
    await metrics.load('from=2026-10-01&to=2026-10-15'); assert.equal(root.hidden, true); assert.equal(paths.length, 0);
    enabled = true; await metrics.load('from=2026-10-01&to=2026-10-15');
    assert.equal(paths[0], '/api/v1/admin/appointments/bookings/metrics?from=2026-10-01&to=2026-10-15');
    assert.equal(root.hidden, false); assert.equal(get('results').hidden, false); assert.equal(get('loading').hidden, true);
    assert.equal(get('metrics').children[4].children[1].textContent, '33,3 %'); assert.equal(get('types').children[0].children[0].textContent, 'Erstgespräch');
    assert.equal(get('types-mobile').children[0].children[0].textContent, 'Erstgespräch');
    api.request = async () => { throw new Error('Offline'); }; await metrics.load('from=2026-10-01&to=2026-10-15');
    assert.equal(get('error').hidden, false); assert.equal(get('error-message').textContent, 'Offline');
    metrics.reset(); assert.equal(root.hidden, true);
});

test('refreshing statistics keeps the last results on screen and shows the notice only when slow', async () => {
    const { root, nodes } = fixture(); let finish;
    const ui = new Statistics(root, { request: () => new Promise(resolve => { finish = resolve; }) });
    let pending = ui.load(); finish(report()); await pending;
    loading.delay = 20;
    try {
        pending = ui.load(); assert.equal(nodes['statistics-results'].hidden, false); assert.equal(nodes['statistics-loading'].hidden, true);
        await new Promise(resolve => setTimeout(resolve, 30)); assert.equal(nodes['statistics-loading'].hidden, false);
        finish(report()); await pending;
        assert.equal(nodes['statistics-results'].hidden, false); assert.equal(nodes['statistics-loading'].hidden, true);
    } finally { loading.delay = 0; }
});
