import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { spawn, execFileSync } from 'node:child_process';
import { readFile, mkdtemp, mkdir, writeFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { resolve, join } from 'node:path';

// Isolated fake credentials and API: never creates accounts or touches installation data.
const root = resolve(new URL('../..', import.meta.url).pathname);
const template = execFileSync('php', [join(root, 'templates/dashboard/api-tokens.php')], { encoding: 'utf8' });
const html = `<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/assets/css/theme.css"><link rel="stylesheet" href="/assets/css/dashboard.css">
<link rel="stylesheet" href="/assets/css/api-tokens.css"><body><button id="trigger">API-Zugänge</button>${template}</body></html>`;
const server = createServer(async (request, response) => {
    if (request.url === '/') return response.end(html);
    if (!/^\/assets\/[\w/.-]+$/.test(request.url) || request.url.includes('..')) { response.writeHead(404); return response.end(); }
    try {
        response.setHeader('Content-Type', request.url.endsWith('.css') ? 'text/css' : 'text/javascript');
        response.end(await readFile(join(root, 'public', request.url)));
    } catch { response.writeHead(404); response.end(); }
});
await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
const profile = await mkdtemp(join(tmpdir(), 'vizyon-token-ui-'));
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
        const { ApiTokens } = await import('/assets/js/dashboard/api-tokens.js');
        const user = { fullName: 'Demo Administrator', groupLabel: 'Administrator' };
        const token = { id: 'a'.repeat(32), name: 'novooa', status: 'active', expiresAt: '2027-01-14T23:59:59Z', lastUsedAt: null };
        window.view = new ApiTokens(document, { request: async (path, body) => body ? { token, plainToken: 'DEMO_ONLY_' + 'x'.repeat(95) } : { user, tokens: [] } });
        view.setAccess(true); await view.open('7', document.getElementById('trigger'));
        view.get('name').value = 'novooa'; await view.create();
    })()`);
    await mkdir(join(root, 'var/ui-tests'), { recursive: true });
    for (const width of [320, 375, 768, 1440]) {
        await call('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: false });
        const layout = await evaluate(`(() => {
            const d = view.get('dialog'), t = view.get('secret'), close = view.get('close');
            const field = t.parentElement.getBoundingClientRect();
            const before = close.getBoundingClientRect().top;
            d.scrollTop = d.scrollHeight;
            const sticky = Math.abs(before - close.getBoundingClientRect().top) < 2;
            d.scrollTop = 0;
            return { overflow: d.scrollWidth > d.clientWidth + 1, fieldWidth: field.width,
                tokenWidth: t.getBoundingClientRect().width, sticky, copyHeight: view.get('copy').getBoundingClientRect().height };
        })()`);
        assert.equal(layout.overflow, false, `No horizontal overflow at ${width}`);
        assert.ok(Math.abs(layout.fieldWidth - layout.tokenWidth) < 2, 'Token fills available width');
        assert.ok(layout.copyHeight >= 48, 'Copy touch target');
        assert.ok(layout.sticky, 'Close remains visible while scrolling');
        const screenshot = await call('Page.captureScreenshot', { format: 'png' });
        await writeFile(join(root, `var/ui-tests/api-tokens-${width}.png`), Buffer.from(screenshot.data, 'base64'));
    }
    await evaluate(`view.close(); if (view.get('secret').value) throw new Error('Secret retained');`);
    console.log('Token dialog: 320/375/768/1440px, full-width token, sticky close, touch targets and secret cleanup passed.');
} finally {
    socket?.close(); chrome.kill();
    await new Promise(resolve => chrome.exitCode !== null ? resolve() : chrome.once('exit', resolve));
    server.close(); await rm(profile, { recursive: true, force: true });
}
