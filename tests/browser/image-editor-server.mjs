import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

// Isolated browser fixture: no application bootstrap, credentials, database or write API.
const root = new URL('../../', import.meta.url);
const render = name => execFileSync('php', ['-r', '$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES); require $argv[1];', fileURLToPath(new URL(`templates/dashboard/${name}.php`, root))], { encoding: 'utf8' });
const html = () => `<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Bildeditor – isolierter Browsertest</title>
<link rel="stylesheet" href="/fixture.css">
${['theme', 'dashboard', 'image-editor'].map(name => `<link rel="stylesheet" href="/assets/css/${name}.css">`).join('')}
<main class="cms-main"><h1>Bildeditor-Test</h1><button id="run-tests" class="button button-primary">Tests starten</button>
<button id="manual" class="button button-secondary">Bildeditor öffnen</button><p id="result" role="status">Bereit. Alle Speicheraufrufe bleiben im Test-Mock.</p>
<button id="portrait" class="button button-secondary">Hochformat prüfen</button>
<button id="large-text" class="button button-secondary">Textgröße 200 % umschalten</button>
<div id="element-fixture"><p id="test-status" role="status"></p><p id="test-readonly" hidden>Nur Lesen</p><fieldset id="test-fields"></fieldset></div>
${render('general')}${render('image-editor')}</main><script type="module" src="/fixture.js"></script></html>`;
const server = createServer(async (request, response) => {
    try {
        const path = new URL(request.url, 'http://localhost').pathname;
        if (path === '/') { response.setHeader('Content-Type', 'text/html; charset=utf-8'); response.end(html()); return; }
        const fixture = ['/fixture.js', '/fixture.css', '/image-demo.js'].includes(path);
        const url = fixture ? new URL(path === '/image-demo.js' ? './image-demo.js' : `./image-editor-fixture.${path.split('.').at(-1)}`, import.meta.url) : new URL(`public${path}`, root);
        if (!fixture && !url.pathname.startsWith(new URL('public/assets/', root).pathname)) { response.writeHead(404).end(); return; }
        response.setHeader('Content-Type', path.endsWith('.css') ? 'text/css' : 'text/javascript'); response.end(await readFile(url));
    } catch { response.writeHead(404).end(); }
});
server.listen(0, '127.0.0.1', () => console.log(`Image editor fixture: http://127.0.0.1:${server.address().port}`));
