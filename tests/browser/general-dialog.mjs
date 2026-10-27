import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { spawn, execFileSync } from 'node:child_process';
import { readFile, mkdtemp, mkdir, writeFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { resolve, join } from 'node:path';
import { seoMediaChecks } from './seo-media-checks.mjs';
import { passwordChecks } from './password-checks.mjs';
import { imageWorkerChecks } from './image-worker-checks.mjs';

// Isolated real templates and assets; no installation accounts or database writes.
const root = resolve(new URL('../..', import.meta.url).pathname);
const version = (await readFile(join(root, 'VERSION'), 'utf8')).trim();
const thumbnail = execFileSync('php', ['-r', '$im=imagecreatetruecolor(32,24); imagefill($im,0,0,imagecolorallocate($im,60,130,85)); imagepng($im);']);
const seoFixture = { fail: false, writes: 0, saved: false, payloads: [] };
const passwordFixture = { requests: [], fail: false, hold: false };
let sessionExpired = false;
const html = execFileSync('php', ['-r', 'require "vendor/autoload.php"; $coreVersion=Vizyon\\Core\\Version::current(); $basePath=""; $adminPath="/admin"; $assetsPath="/assets"; $websiteOrigin=""; $escape=fn($v)=>htmlspecialchars($v, ENT_QUOTES); require "templates/dashboard/index.php";'], { cwd: root, encoding: 'utf8' });
const server = createServer(async (request, response) => {
    if (request.url === '/') return response.end(html);
    if (request.url === '/admin/login') return response.end('<!doctype html><html lang="de"><title>Anmelden</title><h1 id="login-destination">Anmelden</h1></html>');
    if (['/seo-image.png', '/seo-saved.png'].includes(request.url)) { response.setHeader('Content-Type', 'image/png'); return response.end(thumbnail); }
    if (request.url.startsWith('/api/')) {
        if (sessionExpired) { response.writeHead(401, { 'Content-Type': 'application/json' }); return response.end(JSON.stringify({ error: { code: 'login_required', message: 'Bitte zuerst anmelden.' } })); }
        const user = { id: 1, admin: true, username: 'fixture', fullName: 'Fixture Admin', group: 'administrator', groupLabel: 'Administrator' };
        let data = { defaultTitle: 'Softwareentwicklung bei Arif', favicon: null, routing: { defaultLocale: 'de-DE', languages: [{ locale: 'de-DE', label: 'Deutsch' }] } };
        data = { ...data, seo: {}, seoMedia: { preview: { url: seoFixture.saved ? '/seo-saved.png' : '/seo-image.png' } } };
        if (request.method === 'POST' && request.url.endsWith('/general/seo')) {
            let payload = ''; for await (const chunk of request) payload += chunk;
            seoFixture.writes++; seoFixture.payloads.push(payload);
            if (seoFixture.fail) { response.writeHead(500, { 'Content-Type': 'application/json' }); return response.end(JSON.stringify({ error: { code: 'test_error', message: 'Test-Verbindungsfehler' } })); }
            seoFixture.saved = true; data.seoMedia.preview.url = '/seo-saved.png';
        }
        if (request.url.endsWith('/auth/session')) data = { user, csrfToken: 'fixture-csrf', registration: { setupAvailable: false } };
        if (request.url.endsWith('/dashboard')) data = { user, userCount: 1 };
        if (request.url.includes('/general/content')) data = { definitions: {}, locale: 'de-DE', canEdit: true, elements: {}, media: [], values: { version: 0 } };
        if (request.url.startsWith('/api/v1/admin/users?')) data = { users: [user, { id: 2, username: 'moderator', fullName: 'Fixture Moderator', group: 'moderator' }], groups: [{ value: 'administrator', label: 'Administrator' }, { value: 'moderator', label: 'Moderator' }], page: 1, pages: 1 };
        if (request.method === 'POST' && /\/(?:account|users\/\d+)\/password$/.test(request.url)) {
            let payload = ''; for await (const chunk of request) payload += chunk;
            passwordFixture.requests.push({ path: request.url, body: JSON.parse(payload), csrf: request.headers['x-csrf-token'] });
            if (passwordFixture.hold) await new Promise(resolve => { passwordFixture.finish = resolve; });
            if (passwordFixture.fail) { response.writeHead(422, { 'Content-Type': 'application/json' }); return response.end(JSON.stringify({ error: { code: 'current_password_invalid', message: 'Aktuelles Passwort prüfen.', fields: { currentPassword: 'Das aktuelle Passwort ist falsch.' } } })); }
            data = { changed: true, csrfToken: request.url.includes('/account/') ? 'rotated-password-csrf' : null };
        }
        response.setHeader('Content-Type', 'application/json'); return response.end(JSON.stringify({ data }));
    }
    if (!/^\/assets\/[\w/.-]+$/.test(request.url) || request.url.includes('..')) { response.writeHead(404); return response.end(); }
    try {
        response.setHeader('Content-Type', request.url.endsWith('.css') ? 'text/css' : request.url.endsWith('.svg') ? 'image/svg+xml' : 'text/javascript');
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
    const wait = async expression => { for (let attempt = 0; attempt < 80; attempt++) { if (await evaluate(expression)) return;
        await new Promise(resolve => setTimeout(resolve, 50)); } throw new Error('Timed out: ' + expression); };
    await call('Page.enable');
    await call('Page.navigate', { url: `http://127.0.0.1:${server.address().port}/` });
    for (let attempt = 0; attempt < 50; attempt++) {
        if (await evaluate('!!document.getElementById("general-dialog")')) break;
        await new Promise(resolve => setTimeout(resolve, 50));
    }
    await wait('!!document.getElementById("dashboard-content") && !document.getElementById("dashboard-content").hidden');
    await wait('document.querySelector(".cms-brand img").naturalWidth > 0');
    const actions = await evaluate(`['general-dialog','seo-dialog','social-dialog','presentation-dialog','robots-dialog','content-title-dialog','content-seo-dialog','create-user-dialog'].map(id => {
        const dialog=document.getElementById(id), footer=dialog.querySelector('.dialog-actions');
        const buttons=[...footer.querySelectorAll('button')];
        return {id, count:buttons.length, close:buttons[0].type==='button', submit:buttons[1].type==='submit',
            form:!!buttons[1].form, headerClose:!!dialog.querySelector('header button')}; })`);
    for (const action of actions) assert.deepEqual(action, {id:action.id,count:2,close:true,submit:true,form:true,headerClose:false});
    await mkdir(join(root, 'var/ui-tests'), { recursive: true });
    for (const width of [320, 375, 768, 1440]) {
        await call('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: false });
        assert.equal(await evaluate('document.documentElement.scrollWidth > innerWidth + 1'), false);
        assert.equal(await evaluate('document.querySelector(".cms-version").textContent'), 'Version ' + version);
        const versionBounds = await evaluate(`(() => { const r=document.querySelector('.cms-version').getBoundingClientRect(); return {width:r.width,height:r.height,right:r.right}; })()`);
        assert.ok(versionBounds.width > 0 && versionBounds.height > 0 && versionBounds.right <= width, 'Installed version must remain visible in the header.');
        const widths = await evaluate(`[...document.querySelectorAll('.general-seo > button, .general-preferences > button')].map(button => button.getBoundingClientRect().width)`);
        assert.equal(widths.length, 5);
        assert.ok(widths.every(width => Math.abs(width - widths[0]) < 1), 'All five setting buttons must have equal widths.');
        assert.equal(await evaluate('document.getElementById("default-title").getBoundingClientRect().width'), 0);
        let screenshot = await call('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
        await writeFile(join(root, `var/ui-tests/general-compact-${width}.png`), Buffer.from(screenshot.data, 'base64'));
        await evaluate('document.getElementById("general-open").click()');
        await wait('document.getElementById("general-dialog").open && document.getElementById("general-loading").hidden');
        const dialog = await evaluate(`(() => { const node=document.getElementById('general-dialog'); return {
            open:node.open, overflow:node.scrollWidth>node.clientWidth+1,
            touch:document.getElementById('general-close').getBoundingClientRect().height,
            focus:node.contains(document.activeElement) }; })()`);
        assert.equal(dialog.open, true); assert.equal(dialog.overflow, false); assert.ok(dialog.touch >= 48); assert.equal(dialog.focus, true);
        const pair = await evaluate(`['general-close','general-save'].map(id => {const r=document.getElementById(id).getBoundingClientRect();return {top:r.top,width:r.width};})`);
        assert.ok(Math.abs(pair[0].top-pair[1].top)<1, 'Close and save must share one row.');
        assert.ok(Math.abs(pair[0].width-pair[1].width)<1, 'Dialog actions must have equal widths.');
        screenshot = await call('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
        await writeFile(join(root, `var/ui-tests/general-dialog-${width}.png`), Buffer.from(screenshot.data, 'base64'));
        await evaluate(`document.getElementById('default-title').value='Nicht verlieren'; document.getElementById('general-close').click()`);
        await new Promise(resolve => setTimeout(resolve, 25));
        assert.equal(await evaluate('document.activeElement.id'), 'general-open');
        await evaluate('document.getElementById("general-open").click()');
        assert.equal(await evaluate('document.getElementById("default-title").value'), 'Nicht verlieren');
        await call('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
        await call('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
        assert.equal(await evaluate('document.getElementById("general-dialog").open'), false);
    }
    await call('Emulation.setDeviceMetricsOverride', { width: 320, height: 900, deviceScaleFactor: 1, mobile: false });
    await evaluate('document.documentElement.style.fontSize = "200%"');
    const overflowing = await evaluate(`[...document.querySelectorAll('body *')].filter(node => {const r=node.getBoundingClientRect(); return r.width > 0 && r.right > innerWidth + 1;}).map(node => ({tag:node.tagName,class:node.className,width:node.getBoundingClientRect().width,right:node.getBoundingClientRect().right})).slice(0,12)`);
    assert.equal(await evaluate('document.documentElement.scrollWidth > innerWidth + 1'), false, 'Large text must not cause horizontal overflow: ' + JSON.stringify(overflowing));
    assert.equal(await evaluate('document.querySelector(".cms-version").textContent'), 'Version ' + version);
    const enlarged = await call('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
    await writeFile(join(root, 'var/ui-tests/dashboard-version-large-text.png'), Buffer.from(enlarged.data, 'base64'));
    await evaluate('document.documentElement.style.fontSize = ""');
    await imageWorkerChecks(evaluate);
    await seoMediaChecks({ call, evaluate, wait, fixture: seoFixture, root });
    await passwordChecks({ call, evaluate, wait, fixture: passwordFixture, root });
    await evaluate('document.querySelector("a[data-area=general]").click(); document.getElementById("general-open").click()');
    await wait('document.getElementById("general-dialog").open && document.getElementById("general-loading").hidden');
    sessionExpired = true;
    await evaluate('document.getElementById("default-title").value="Unsaved fixture"; document.getElementById("general-save").click()');
    await wait('location.pathname === "/admin/login" && !!document.getElementById("login-destination")');
    console.log('Expired session during a settings save redirects directly to login.');
    console.log('General dialogs and installed version: 320/375/768/1440px, 200% text, no overflow, touch targets, focus, Escape and retained input passed.');
} finally {
    socket?.close(); chrome.kill();
    await new Promise(resolve => chrome.exitCode !== null ? resolve() : chrome.once('exit', resolve));
    server.close(); await rm(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 100 });
}
