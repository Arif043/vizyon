import assert from 'node:assert/strict';
import { writeFile } from 'node:fs/promises';

// Exercises real templates and native events; all tracking/report writes are mocked.
const endpoint = process.env.BROWSER_CDP_URL; const origin = process.env.STATISTICS_TEST_ORIGIN || 'http://localhost:8889';
if (!endpoint) throw new Error('Set BROWSER_CDP_URL to an isolated Chrome debugging endpoint.');
const target = (await (await fetch(endpoint + '/json/list')).json()).find(item => item.type === 'page');
const socket = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve => socket.addEventListener('open', resolve, { once: true }));
let sequence = 0; const pending = new Map();
socket.addEventListener('message', event => {
    const result = JSON.parse(event.data); const operation = pending.get(result.id);
    if (!operation) return;
    pending.delete(result.id); result.error ? operation.reject(new Error(JSON.stringify(result.error))) : operation.resolve(result.result);
});
const call = (method, params = {}) => new Promise((resolve, reject) => {
    const id = ++sequence; pending.set(id, { resolve, reject }); socket.send(JSON.stringify({ id, method, params }));
});
async function evaluate(expression) {
    const result = await call('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
    if (result.exceptionDetails) throw new Error(JSON.stringify(result.exceptionDetails));
    return result.result.value;
}
async function ready(expression) {
    for (let attempt = 0; attempt < 100; attempt++) {
        if (await evaluate(expression)) return;
        await new Promise(resolve => setTimeout(resolve, 50));
    }
    throw new Error('Statistics UI did not become ready.');
}
try {
    await call('Network.enable');
    await call('Network.setBlockedURLs', { urls: ['*api/v1/statistics/collect*'] });
    await call('Page.navigate', { url: origin + '/' });
    await ready(`!!document.querySelector('[data-website-statistics]')`);
    const visitor = await evaluate(`(async () => {
        const { PageTracker } = await import('/assets/vizyon/js/statistics/tracker.js');
        const original = document.querySelector('[data-website-statistics]'); const root = original.cloneNode(true); original.replaceWith(root);
        const requests = []; const storage = new Map();
        const env = { document, navigator: { sendBeacon: () => true }, sessionStorage: {
            getItem: key => storage.get(key), setItem: (key, value) => storage.set(key, value), removeItem: key => storage.delete(key),
        }, performance, get innerHeight() { return innerHeight; }, get scrollY() { return scrollY; },
            addEventListener: window.addEventListener.bind(window), setInterval: window.setInterval.bind(window), clearInterval: window.clearInterval.bind(window),
            setTimeout: window.setTimeout.bind(window), clearTimeout: window.clearTimeout.bind(window),
            requestAnimationFrame: window.requestAnimationFrame.bind(window),
            fetch: async (url, options) => { requests.push(JSON.parse(options.body)); return { ok: true }; } };
        const tracker = new PageTracker(root, env);
        if (requests.length || storage.size) throw new Error('No measurement or visit storage is allowed before consent.');
        tracker.get('consent').click(); while (tracker.sending) await new Promise(resolve => setTimeout(resolve, 0));
        if (requests.length !== 1 || !/^[a-f0-9]{32}$/.test(requests[0].visitId)) throw new Error('Consent must start one measurement: ' + JSON.stringify({ requests, checked: tracker.get('consent').checked, active: tracker.active, blocked: tracker.blocked }));
        tracker.get('consent').click(); await tracker.send();
        window.statisticsVisitor = tracker;
        return { requests: requests.length, stopped: !tracker.active, status: tracker.get('status').textContent,
            fields: Object.keys(requests[0]).sort() };
    })()`);
    assert.equal(visitor.requests, 1); assert.equal(visitor.stopped, true); assert.match(visitor.status, /deaktiviert/);
    assert.deepEqual(visitor.fields, ['activeMs', 'scrollDepth', 'token', 'viewId', 'visitId']);
    for (const width of [320, 375, 768, 1440]) {
        await call('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: false });
        const layout = await evaluate(`({ width: innerWidth, scroll: document.documentElement.scrollWidth,
            label: document.querySelector('.statistics-consent-label').getBoundingClientRect().height,
            checkbox: document.querySelector('[data-statistics=consent]').getBoundingClientRect().width })`);
        assert.equal(layout.width, width);
        assert.ok(layout.scroll <= layout.width); assert.ok(layout.label >= 48 && layout.checkbox >= 48);
    }
    await call('Page.navigate', { url: origin + '/admin#statistics' });
    await ready(`!!document.querySelector('#dashboard-guest:not([hidden])')`);
    const dashboard = await evaluate(`(async () => {
        const original = document.querySelector('#statistics-panel'); const root = original.cloneNode(true); original.replaceWith(root);
        for (let node = root; node; node = node.parentElement) node.hidden = false;
        for (const id of ['dashboard-guest', 'dashboard-error', 'dashboard-loading']) document.getElementById(id).hidden = true;
        const { Statistics } = await import('/assets/vizyon/js/dashboard/statistics.js');
        let fail = true;
        const data = { from: '2026-10-01', to: '2026-10-15', summary: { pageViews: 3, visits: 2, pagesPerVisit: 1.5,
            averageVisitSeconds: 105, averagePageSeconds: 70, scrollDepth: 73.3 },
            pages: [{ path: '/de/' + 'sehr-langer-pfad-'.repeat(40), pageViews: 3, visits: 2, averageMs: 70000, scrollDepth: 73.3 }],
            daily: [{ day: '2026-10-15', pageViews: 3, visits: 2 }] };
        const api = { request: async () => { if (fail) throw new Error('Test-Verbindungsfehler'); return data; } };
        const ui = new Statistics(root, api); await ui.load();
        if (ui.get('error').hidden) throw new Error('Missing retry state.');
        fail = false; ui.get('retry').click(); while (!ui.get('loading').hidden) await new Promise(resolve => setTimeout(resolve, 0));
        if (ui.get('results').hidden || ui.get('averagePageSeconds').textContent !== '1 min 10 s') throw new Error('Missing summary data.');
        window.statisticsDashboard = ui;
        return { visible: !ui.get('results').hidden, metrics: root.querySelectorAll('.statistics-metrics dd').length };
    })()`);
    assert.equal(dashboard.visible, true); assert.equal(dashboard.metrics, 6);
    for (const [width, height] of [[320, 900], [375, 900], [768, 900], [1440, 900], [812, 375]]) {
        await call('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: false });
        const layout = await evaluate(`({ width: innerWidth, scroll: document.documentElement.scrollWidth,
            targets: [...document.querySelectorAll('#statistics-filter input, #statistics-filter button')].map(element => ({ width: element.getBoundingClientRect().width, height: element.getBoundingClientRect().height })) })`);
        assert.equal(layout.width, width);
        assert.ok(layout.scroll <= layout.width, 'Statistics must not cause horizontal page overflow.');
        assert.ok(layout.targets.every(target => target.width >= 48 && target.height >= 48));
    }
    await call('DOM.enable'); await call('CSS.enable');
    const frame = (await call('Page.getFrameTree')).frameTree.frame.id;
    const sheet = await call('CSS.createStyleSheet', { frameId: frame });
    await call('CSS.setStyleSheetText', { styleSheetId: sheet.styleSheetId, text: ':root { font-size: 200% !important; }' });
    await call('Emulation.setDeviceMetricsOverride', { width: 375, height: 900, deviceScaleFactor: 1, mobile: false });
    await call('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-reduced-motion', value: 'reduce' }] });
    const enlarged = await evaluate(`({ width: innerWidth, scroll: document.documentElement.scrollWidth })`);
    assert.equal(enlarged.width, 375); assert.ok(enlarged.scroll <= enlarged.width);
    await call('CSS.setStyleSheetText', { styleSheetId: sheet.styleSheetId, text: '' });
    await call('Emulation.setDeviceMetricsOverride', { width: 1440, height: 1100, deviceScaleFactor: 1, mobile: false });
    if (process.env.STATISTICS_SCREENSHOT) {
        const screenshot = await call('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
        await writeFile(process.env.STATISTICS_SCREENSHOT, Buffer.from(screenshot.data, 'base64'));
    }
    await evaluate(`window.statisticsDashboard.reset()`);
    assert.equal(await evaluate(`document.querySelector('#statistics-results').hidden`), true);
    console.log('Real DOM: statistics consent/withdrawal, retry, six metrics, session reset and responsive layouts passed (mock collection only).');
} finally { socket.close(); }
