import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { spawn, execFileSync } from 'node:child_process';
import { readFile, mkdtemp, mkdir, writeFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { resolve, join } from 'node:path';

// Real auth templates and scripts with an isolated in-memory HTTP API; no database or real credentials.
const root = resolve(new URL('../..', import.meta.url).pathname);
const html = execFileSync('php', ['-r', 'require "vendor/autoload.php"; $assetsPath="/assets"; $basePath=""; $adminPath="/admin"; $mode="register"; $title="Registrieren"; $escape=fn($v)=>htmlspecialchars($v, ENT_QUOTES); require "templates/auth/access.php";'], { cwd: root });
const choices = JSON.parse(execFileSync('php', ['-r', String.raw`require "vendor/autoload.php"; echo json_encode(\Vizyon\Feature\General\Model\PresentationSettings::options());`], { cwd: root, encoding: 'utf8' }));
let registered = false, authenticated = false, finished = false, registrations = 0, saves = 0;
const csrf = 'isolated-browser-token';
const server = createServer(async (request, response) => {
    const json = (data, status = 200) => { response.writeHead(status, { 'Content-Type': 'application/json' }); response.end(JSON.stringify(data)); };
    if (request.url.startsWith('/api/')) {
        if (request.method === 'POST' && request.headers['x-csrf-token'] !== csrf) return json({ error: { message: 'CSRF' } }, 403);
        if (request.url.endsWith('/auth/session')) return json({ data: { csrfToken: csrf, user: authenticated ? { admin: true } : null, onboardingRequired: authenticated && !finished, registration: { setupAvailable: !registered } } });
        if (request.url.endsWith('/auth/setup')) { registered = true; registrations++; return json({ data: { admin: true } }, 201); }
        if (request.url.endsWith('/auth/login')) { authenticated = true; return json({ data: { csrfToken: csrf, user: { admin: true }, onboardingRequired: !finished } }); }
        if (request.url.endsWith('/presentation-options')) return json({ data: choices });
        if (request.url.endsWith('/general')) return json({ data: { presentation: {} } });
        if (request.url.endsWith('/initialize')) {
            saves++;
            if (saves === 1) return json({ error: { message: 'Bitte die Zeitzone prüfen.', fields: { timezone: 'Bitte eine gültige Zeitzone wählen.' } } }, 422);
            finished = true; return json({ data: { presentation: {} } });
        }
        return json({ error: { message: 'Not found' } }, 404);
    }
    if (request.url === '/admin') return response.end('<!doctype html><title>Dashboard</title><h1 id="dashboard">Dashboard</h1>');
    if (request.url === '/admin/register') { response.setHeader('Content-Type', 'text/html; charset=utf-8'); return response.end(html); }
    if (!/^\/assets\/[\w/.-]+$/.test(request.url) || request.url.includes('..')) { response.writeHead(404); return response.end(); }
    try {
        response.setHeader('Content-Type', request.url.endsWith('.css') ? 'text/css' : request.url.endsWith('.svg') ? 'image/svg+xml' : 'text/javascript');
        response.end(await readFile(join(root, 'public', request.url)));
    } catch { response.writeHead(404); response.end(); }
});
await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
const profile = await mkdtemp(join(tmpdir(), 'vizyon-onboarding-browser-'));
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
    const wait = async expression => { for (let attempt = 0; attempt < 80; attempt++) { if (await evaluate(expression)) return;
        await new Promise(resolve => setTimeout(resolve, 50)); } throw new Error('Timed out: ' + expression); };
    await call('Page.enable');
    await call('Page.navigate', { url: `http://127.0.0.1:${server.address().port}/admin/register` });
    await wait('!!document.querySelector("#auth-form:not([hidden])") && document.getElementById("loading-state").hidden');
    await evaluate(`(() => { document.getElementById('full-name').value = 'Fixture Admin'; document.getElementById('username').value = 'fixture-admin'; document.getElementById('password').value = 'fixture-password-long'; document.getElementById('auth-form').requestSubmit(); })()`);
    await wait('!!document.querySelector("#setup-form:not([hidden])") && document.getElementById("setup-loading").hidden');
    assert.equal(registrations, 1);
    assert.equal(await evaluate('document.getElementById("password").value'), '');
    await call('Page.reload');
    await wait('!!document.querySelector("#setup-form:not([hidden])") && document.getElementById("setup-loading").hidden');
    assert.equal(registrations, 1, 'Reload must not register a second account.');
    await mkdir(join(root, 'var/ui-tests'), { recursive: true });
    for (const width of [320, 375, 768, 1440]) {
        await call('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: false });
        const state = await evaluate(`({ overflow: document.documentElement.scrollWidth > innerWidth + 1,
            touch: document.getElementById('setup-language').getBoundingClientRect().height,
            nav: getComputedStyle(document.querySelector('.access-nav')).display })`);
        assert.equal(state.overflow, false, 'No overflow at ' + width); assert.ok(state.touch >= 48); assert.equal(state.nav, 'none');
        const screenshot = await call('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
        await writeFile(join(root, `var/ui-tests/installation-${width}.png`), Buffer.from(screenshot.data, 'base64'));
    }
    await evaluate(`(() => { for (const [name, value] of Object.entries({language:'de-DE',timezone:'Europe/Berlin',dateFormat:'day_month_year',timeFormat:'24h'})) document.getElementById('setup-'+name).value=value; document.getElementById('setup-form').requestSubmit(); })()`);
    await wait('!document.getElementById("setup-error").hidden');
    assert.equal(await evaluate('document.getElementById("setup-timezone").value'), 'Europe/Berlin');
    assert.equal(await evaluate('document.getElementById("setup-timezone").getAttribute("aria-invalid")'), 'true');
    await evaluate('document.getElementById("setup-retry").click()');
    await wait('!!document.getElementById("dashboard")');
    assert.equal(registrations, 1); assert.equal(saves, 2); assert.equal(finished, true);
    console.log('Onboarding browser: register → slide → reload/resume → 422/retry → dashboard; 320/375/768/1440px passed.');
} finally {
    socket?.close(); chrome.kill();
    await new Promise(resolve => chrome.exitCode !== null ? resolve() : chrome.once('exit', resolve));
    server.close(); await rm(profile, { recursive: true, force: true });
}
