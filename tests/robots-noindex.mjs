import { test } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { fixture, detail, definition } from './Feature/Content/ui-fixture.mjs';

const render = file => execFileSync('php', ['-r', `$escape = fn ($v) => htmlspecialchars((string) $v); $basePath = ''; require "templates/dashboard/${file}";`],
    { cwd: new URL('..', import.meta.url), encoding: 'utf8' });

test('robots.txt explains that blocked pages never show their noindex', () => {
    const html = render('robots.php');
    assert.match(html, /aria-describedby="[^"]*\brobots-noindex-hint\b/);
    assert.match(html, /<p id="robots-noindex-hint" class="general-hint">[^<]*rufen Suchmaschinen nicht ab[^<]*noindex setzen\.<\/p>/);
});

test('site-wide noindex says it only works on pages robots.txt does not block', () => {
    assert.match(render('seo.php'), /<p id="seo-robots-hint" class="general-hint">[^<]*nur auf Seiten, die robots\.txt nicht sperrt/);
});

test('page indexing keeps its own help and adds the robots.txt note', async () => {
    const seoFields = { robots: { ...definition, label: 'Indexierung', help: 'Eigene Hilfe.', validation: { allowedValues: ['index, follow', 'noindex, follow'] } },
        description: { ...definition, label: 'Meta-Beschreibung', help: 'Nur Beschreibung.' } };
    const { browser, nodes } = fixture(async () => ({ ...detail(), seoFields, values: { title: '', seo: {}, version: 0 } }));
    await browser.load('#content/home');
    assert.match(nodes['content-field-seo-robots-hint'].textContent, /^Eigene Hilfe\. noindex wirkt nur, wenn robots\.txt diese Seite nicht sperrt/);
    assert.equal(nodes['content-field-seo-description-hint'].textContent, 'Nur Beschreibung.');
});
