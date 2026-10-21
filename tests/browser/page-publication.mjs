import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { spawn, execFileSync } from 'node:child_process';
import { readFile, mkdtemp, mkdir, writeFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { resolve, join } from 'node:path';

// Isolated fake credentials and API: never creates accounts or touches installation data.
const root = resolve(new URL('../..', import.meta.url).pathname);
const template = execFileSync('php', ['-r', '$assetsPath="/assets"; $escape=fn($v)=>htmlspecialchars($v, ENT_QUOTES); require "templates/dashboard/content.php";'], { cwd: root, encoding: 'utf8' });
const html = `<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/assets/css/theme.css"><link rel="stylesheet" href="/assets/css/dashboard.css">
<body><main class="cms-main">${template}</main></body></html>`;
const server = createServer(async (request, response) => {
    if (request.url === '/') return response.end(html);
    if (!/^\/assets\/[\w/.-]+$/.test(request.url) || request.url.includes('..')) { response.writeHead(404); return response.end(); }
    try {
        response.setHeader('Content-Type', request.url.endsWith('.css') ? 'text/css' : 'text/javascript');
        response.end(await readFile(join(root, 'public', request.url)));
    } catch { response.writeHead(404); response.end(); }
});
await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
const profile = await mkdtemp(join(tmpdir(), 'vizyon-page-publication-'));
const chrome = spawn('/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', [
    '--headless=new', '--no-first-run', '--no-default-browser-check', '--remote-debugging-port=0', `--user-data-dir=${profile}`, 'about:blank',
], { stdio: ['ignore', 'ignore', 'pipe'] });
let socket;
try {
    const debuggerUrl = await new Promise((resolve, reject) => {
        let output = '';
        const timeout = setTimeout(() => reject(new Error('Chrome startup timed out')), 15000);
        chrome.stderr.on('data', data => {
            output += data;
            const match = output.match(/DevTools listening on (ws:\/\/[^\s]+)/);
            if (match) { clearTimeout(timeout); resolve(match[1]); }
        });
        chrome.on('error', reject);
    });
    const endpoint = new URL(debuggerUrl);
    const targets = await (await fetch(`http://${endpoint.host}/json/list`)).json();
    socket = new WebSocket(targets.find(target => target.type === 'page').webSocketDebuggerUrl);
    await new Promise(resolve => socket.addEventListener('open', resolve, { once: true }));
    let sequence = 0; const pending = new Map();
    socket.addEventListener('message', event => {
        const data = JSON.parse(event.data); const operation = pending.get(data.id);
        if (!operation) return;
        pending.delete(data.id); data.error ? operation.reject(data.error) : operation.resolve(data.result);
    });
    const call = (method, params = {}) => new Promise((resolve, reject) => {
        const id = ++sequence; pending.set(id, { resolve, reject }); socket.send(JSON.stringify({ id, method, params }));
    });
    const evaluate = async expression => {
        const result = await call('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
        if (result.exceptionDetails) throw new Error(JSON.stringify(result.exceptionDetails));
        return result.result.value;
    };
    await call('Page.enable');
    await call('Page.navigate', { url: `http://127.0.0.1:${server.address().port}/` });
    for (let attempt = 0; attempt < 50; attempt++) {
        if (await evaluate('!!document.getElementById("api-tokens-dialog")')) break;
        await new Promise(resolve => setTimeout(resolve, 100));
    }
    await evaluate(`(async () => {
        const { ContentBrowser } = await import('/assets/js/dashboard/content.js');
        const { dialogs } = await import('/assets/js/dashboard/action-dialog.js');
        dialogs.confirm = async () => true;
        window.page = { key: 'home', label: 'Startseite', path: '/', locale: 'de-DE', canEdit: true,
            schemaHash: 'hash', values: { title: 'Startseite', seo: {}, version: 1 }, status: 'draft',
            titleDefinition: { type: 'text', label: 'Seitentitel' }, defaultTitle: 'Vizyon', seoFields: {},
            sections: [{ key: 'hero', label: 'Titelbereich', elements: [], elementCount: 0 }], media: [] };
        const api = { basePath: '', contentLocale: 'de-DE', request: async (path, body) => {
            if (path.includes('/publish?')) window.page = { ...page, status: 'published', values: { ...page.values, version: page.values.version + 1 } };
            if (path.includes('/unpublish?')) window.page = { ...page, status: 'draft', values: { ...page.values, version: page.values.version + 1 } };
            return window.page;
        } };
        window.browser = new ContentBrowser(document.getElementById('content-browser'), api);
        await browser.load('#content/home');
    })()`);
    await mkdir(join(root, 'var/ui-tests'), { recursive: true });
    for (const width of [320, 375, 768, 1440]) {
        await call('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: false });
        await evaluate(`(async () => {
            page = { ...page, status: 'draft' }; await browser.load('#content/home', true);
        })()`);
        const state = await evaluate(`(() => ({
            overflow: document.documentElement.scrollWidth > innerWidth + 1,
            touch: document.getElementById('content-publish').getBoundingClientRect().height
        }))()`);
        assert.equal(state.overflow, false, 'No overflow at ' + width); assert.ok(state.touch >= 48);
        await evaluate(`browser.publication.change('publish')`);
        assert.match(await evaluate('document.getElementById("content-publication-status").textContent'), /Veröffentlicht/);
        const screenshot = await call('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
        await writeFile(join(root, 'var/ui-tests/page-publication-' + width + '.png'), Buffer.from(screenshot.data, 'base64'));
        await evaluate(`browser.publication.change('unpublish')`);
        assert.match(await evaluate('document.getElementById("content-publication-status").textContent'), /Entwurf/);
    }
    console.log('Page publication UI: 320/375/768/1440px; no overflow, touch targets, publish/withdraw and status passed.');
} finally {
    socket?.close(); chrome.kill();
    await new Promise(resolve => chrome.exitCode !== null ? resolve() : chrome.once('exit', resolve));
    server.close(); await rm(profile, { recursive: true, force: true });
}


