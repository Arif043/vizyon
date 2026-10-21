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
const profile = await mkdtemp(join(tmpdir(), 'vizyon-media-variants-'));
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
        const { ElementForm } = await import('/assets/js/dashboard/element-form.js');
        document.getElementById('content-section').hidden = false;
        document.getElementById('content-section-title').textContent = 'Bilder und Videos';
        window.editor = new ElementForm(document.getElementById('content-browser'), () => {});
        editor.render({
            image: { type: 'image', label: 'Titelbild', order: 0 },
            video: { type: 'video', label: 'Video', order: 1 }
        }, true);
    })()`);
    await mkdir(join(root, 'var/ui-tests'), { recursive: true });
    for (const width of [320, 375, 768, 1440]) {
        await call('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: false });
        const state = await evaluate(`(() => {
            const details = [...document.querySelectorAll('.element-mobile-variant')];
            details.forEach(node => node.open = true);
            const mobile = document.getElementById('element-' + editor.state.image.mobile.id + '-file');
            editor.errors({ 'elements.image.mobile': 'Mobile-Datei konnte nicht verarbeitet werden.' });
            return { overflow: document.documentElement.scrollWidth > innerWidth + 1,
                target: details[0].querySelector('summary').getBoundingClientRect().height,
                invalid: mobile.getAttribute('aria-invalid'), open: details[0].open,
                label: document.querySelector('label[for="' + mobile.id + '"]').textContent };
        })()`);
        assert.equal(state.overflow, false, 'No overflow at ' + width);
        assert.ok(state.target >= 48); assert.equal(state.open, true);
        assert.equal(state.invalid, 'true'); assert.equal(state.label, 'Mobile-Datei');
        const screenshot = await call('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
        await writeFile(join(root, 'var/ui-tests/media-variants-' + width + '.png'), Buffer.from(screenshot.data, 'base64'));
    }
    await evaluate(`(() => {
        editor.state.image.mediaId = 'desktop';
        editor.state.image.mobile.mediaId = 'mobile';
        editor.redraw();
        const details = document.querySelector('.element-mobile-variant');
        if (!details.open) throw new Error('Saved variant is collapsed');
        editor.access(true);
        if (!editor.get('fields').disabled) throw new Error('Fields active while saving');
        editor.access(false);
        details.open = false;
        editor.errors({ 'elements.image.mobile.alt': 'Beschreibung ergänzen.' });
        if (!details.open) throw new Error('Invalid mobile field stays hidden');
    })()`);
    console.log('Image/video variants: 320/375/768/1440px; labels, 48px targets, expanded field errors and saving state passed.');
} finally {
    socket?.close(); chrome.kill();
    await new Promise(resolve => chrome.exitCode !== null ? resolve() : chrome.once('exit', resolve));
    server.close(); await rm(profile, { recursive: true, force: true });
}

