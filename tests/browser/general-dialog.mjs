import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { spawn, execFileSync } from 'node:child_process';
import { readFile, mkdtemp, mkdir, writeFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { resolve, join } from 'node:path';

// Isolated real templates and assets; no installation accounts or database writes.
const root = resolve(new URL('../..', import.meta.url).pathname);
const template = execFileSync('php', ['-r', 'require "vendor/autoload.php"; $basePath=""; $assetsPath="/assets"; $websiteOrigin=""; $escape=fn($v)=>htmlspecialchars($v, ENT_QUOTES); require "templates/dashboard/general.php";'], { cwd: root, encoding: 'utf8' });
const html = `<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/assets/css/theme.css"><link rel="stylesheet" href="/assets/css/dashboard.css">
<body><div class="cms-shell" data-area="general"><main class="cms-main"><h1>Allgemein</h1>${template}</main></div></body></html>`;
const server = createServer(async (request, response) => {
    if (request.url === '/') return response.end(html);
    if (!/^\/assets\/[\w/.-]+$/.test(request.url) || request.url.includes('..')) { response.writeHead(404); return response.end(); }
    try {
        response.setHeader('Content-Type', request.url.endsWith('.css') ? 'text/css' : 'text/javascript');
        response.end(await readFile(join(root, 'public', request.url)));
    } catch { response.writeHead(404); response.end(); }
});
await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
const profile = await mkdtemp(join(tmpdir(), 'vizyon-general-dialog-'));
const chrome = spawn('/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', [
    '--headless=new', '--no-first-run', '--no-default-browser-check', '--remote-debugging-port=0', `--user-data-dir=${profile}`, 'about:blank',
], { stdio: ['ignore', 'ignore', 'pipe'] });
let socket;
try {
    const debuggerUrl = await new Promise((resolve, reject) => {
        let output = ''; const timeout = setTimeout(() => reject(new Error('Chrome startup timed out')), 15000);
        chrome.stderr.on('data', data => { output += data; const match = output.match(/DevTools listening on (ws:\/\/[^\s]+)/);
            if (match) { clearTimeout(timeout); resolve(match[1]); } });
        chrome.on('error', reject);
    });
    const endpoint = new URL(debuggerUrl);
    const targets = await (await fetch(`http://${endpoint.host}/json/list`)).json();
    socket = new WebSocket(targets.find(target => target.type === 'page').webSocketDebuggerUrl);
    await new Promise(resolve => socket.addEventListener('open', resolve, { once: true }));
    let sequence = 0; const pending = new Map();
    socket.addEventListener('message', event => { const data = JSON.parse(event.data), operation = pending.get(data.id);
        if (operation) { pending.delete(data.id); data.error ? operation.reject(data.error) : operation.resolve(data.result); } });
    const call = (method, params = {}) => new Promise((resolve, reject) => { const id = ++sequence; pending.set(id, { resolve, reject }); socket.send(JSON.stringify({ id, method, params })); });
    const evaluate = async expression => { const result = await call('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
        if (result.exceptionDetails) throw new Error(JSON.stringify(result.exceptionDetails)); return result.result.value; };
    await call('Page.enable');
    await call('Page.navigate', { url: `http://127.0.0.1:${server.address().port}/` });
    for (let attempt = 0; attempt < 50; attempt++) {
        if (await evaluate('!!document.getElementById("general-dialog")')) break;
        await new Promise(resolve => setTimeout(resolve, 50));
    }
    await evaluate(`(async () => { const { GeneralSettings } = await import('/assets/js/dashboard/general.js');
        window.general = new GeneralSettings(document.getElementById('general-settings'), { request: async () => ({defaultTitle:'Softwareentwicklung bei Arif',favicon:null}) }); general.setAccess(true); })()`);
    await mkdir(join(root, 'var/ui-tests'), { recursive: true });
    for (const width of [320, 375, 768, 1440]) {
        await call('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: false });
        assert.equal(await evaluate('document.documentElement.scrollWidth > innerWidth + 1'), false);
        assert.equal(await evaluate('document.getElementById("default-title").getBoundingClientRect().width'), 0);
        let screenshot = await call('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
        await writeFile(join(root, `var/ui-tests/general-compact-${width}.png`), Buffer.from(screenshot.data, 'base64'));
        await evaluate('general.open()');
        const dialog = await evaluate(`(() => { const node=document.getElementById('general-dialog'); return {
            open:node.open, overflow:node.scrollWidth>node.clientWidth+1,
            touch:document.getElementById('general-close').getBoundingClientRect().height,
            focus:node.contains(document.activeElement) }; })()`);
        assert.equal(dialog.open, true); assert.equal(dialog.overflow, false); assert.ok(dialog.touch >= 48); assert.equal(dialog.focus, true);
        screenshot = await call('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
        await writeFile(join(root, `var/ui-tests/general-dialog-${width}.png`), Buffer.from(screenshot.data, 'base64'));
        await evaluate(`document.getElementById('default-title').value='Nicht verlieren'; general.close()`);
        await new Promise(resolve => setTimeout(resolve, 25));
        assert.equal(await evaluate('document.activeElement.id'), 'general-open');
        await evaluate('general.open()');
        assert.equal(await evaluate('document.getElementById("default-title").value'), 'Nicht verlieren');
        await call('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
        await call('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
        assert.equal(await evaluate('document.getElementById("general-dialog").open'), false);
    }
    console.log('General compact row/dialog: 320/375/768/1440px, no overflow, touch targets, focus, Escape and retained drafts passed.');
} finally {
    socket?.close(); chrome.kill();
    await new Promise(resolve => chrome.exitCode !== null ? resolve() : chrome.once('exit', resolve));
    server.close(); await rm(profile, { recursive: true, force: true });
}
