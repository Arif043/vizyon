import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

// Isolated UI fixture: no CMS bootstrap, real accounts, database or persistent writes.
const root = new URL('../../', import.meta.url);
const render = name => execFileSync('php', ['-r', '$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES); $popupContext = ["endpoint" => "/api/v1/popups?pageKey=home&locale=de-DE", "assetsPath" => "/assets", "basePath" => ""]; require $argv[1];', fileURLToPath(new URL(`templates/${name}.php`, root))], { encoding: 'utf8' });
const html = () => `<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Popup-Kampagnen – isolierter Test</title>
${['theme', 'dashboard', 'campaigns', 'popups', 'image-editor'].map(name => `<link rel="stylesheet" href="/assets/css/${name}.css">`).join('')}
<link rel="stylesheet" href="/fixture.css"></head><body><main class="cms-main" data-dashboard><h1>Popups</h1>
<button id="tests" type="button" class="button button-primary">Tests starten</button><button id="manual" type="button" class="button button-secondary">Kampagnen öffnen</button><button id="website" type="button" class="button button-secondary">Website-Popup anzeigen</button>
<button id="large" type="button" class="button button-secondary">Textgröße 200 %</button>
<p id="result" role="status">Isolierter Test. Alle Schreibzugriffe bleiben im lokalen Speicher-Mock.</p>
${render('dashboard/campaigns')}${render('dashboard/image-editor')}
${render('website/popups').replace(/<script[^>]+bootstrap\.js[^>]*><\/script>/, '')}
</main><script type="module" src="/fixture.js"></script></body></html>`;
createServer(async (request, response) => {
    try {
        const path = new URL(request.url, 'http://localhost').pathname;
        if (path === '/') { response.setHeader('Content-Type', 'text/html; charset=utf-8'); response.end(html()); return; }
        const fixture = ['/fixture.js', '/fixture.css'].includes(path);
        const file = fixture ? new URL(`./popups-fixture.${path.split('.').at(-1)}`, import.meta.url) : new URL(`public${path}`, root);
        if (!fixture && !file.pathname.startsWith(new URL('public/assets/', root).pathname)) { response.writeHead(404).end(); return; }
        response.setHeader('Content-Type', path.endsWith('.css') ? 'text/css' : 'text/javascript'); response.end(await readFile(file));
    } catch { response.writeHead(404).end(); }
}).listen(0, '127.0.0.1', function () { console.log(`Popup fixture: http://127.0.0.1:${this.address().port}`); });
