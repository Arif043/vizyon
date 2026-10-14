import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const source = await readFile(new URL('../public/assets/js/dashboard/seo.js', import.meta.url), 'utf8');
const previewSource = await readFile(new URL('../public/assets/js/dashboard/seo-preview.js', import.meta.url), 'utf8');
const previewUrl = `data:text/javascript;base64,${Buffer.from(previewSource).toString('base64')}`;
const { SeoSettings, headPreview } = await import(`data:text/javascript;base64,${Buffer.from(source.replaceAll("'./seo-preview.js'", JSON.stringify(previewUrl))).toString('base64')}`);
const { previewNotes } = await import(previewUrl);
globalThis.document = { createElement: () => ({ value: '', textContent: '' }) };

function fixture(api) {
    const nodes = {};
    const root = { querySelector(selector) {
        return nodes[selector.slice(1)] ??= { hidden: true, value: '', open: false, events: {}, attributes: {},
            addEventListener(name, listener) { this.events[name] = listener; }, focus() { this.focused = true; },
            setAttribute(name, value) { this.attributes[name] = value; }, reportValidity() { return true; },
            replaceChildren(...children) { this.children = children; },
            showModal() { this.open = true; }, close() { this.open = false; this.events.close?.(); } };
    } };
    return { seo: new SeoSettings(root, api), nodes };
}

test('modal exposes loading, empty, success and error/retry states', async () => {
    let finish;
    const { seo, nodes } = fixture({ request: () => new Promise(resolve => { finish = resolve; }) });
    seo.setAccess(true);
    const pending = seo.open();
    assert.equal(nodes['seo-dialog'].open, true);
    assert.equal(nodes['seo-loading'].hidden, false);
    assert.equal(nodes['seo-fields'].disabled, true);
    finish({ seo: {} });
    await pending;
    assert.equal(nodes['seo-form'].hidden, false);
    assert.equal(nodes['seo-empty'].hidden, false);
    seo.loaded = false;
    seo.api.request = async () => { throw new Error('Offline'); };
    await seo.load();
    assert.equal(nodes['seo-error'].hidden, false);
    assert.equal(nodes['seo-error'].focused, true);
    seo.api.request = async () => ({ seo: { description: 'Website' } });
    await seo.retry();
    assert.equal(nodes['seo-error'].hidden, true);
    assert.equal(nodes['seo-empty'].hidden, true);
});

test('SEO saves independently and preserves drafts on errors and dialog dismissal', async () => {
    let submitted;
    const { seo, nodes } = fixture({ request: async (path, payload) => {
        submitted = [path, payload]; throw new Error('Failed');
    } });
    seo.setAccess(true);
    seo.loaded = true;
    seo.render({ description: 'Draft' });
    await seo.open();
    await seo.save();
    assert.equal(submitted[0], '/api/v1/admin/general/seo');
    assert.equal(submitted[1].description, 'Draft');
    assert.equal('defaultTitle' in submitted[1], false);
    assert.equal('favicon' in submitted[1], false);
    seo.close();
    assert.equal(nodes['seo-open'].focused, true);
    await seo.open();
    assert.equal(nodes['seo-description-field'].value, 'Draft');
    seo.api.request = async () => ({ seo: submitted[1] });
    await seo.retry();
    assert.equal(nodes['seo-success'].hidden, false);
});

test('readonly access and in-flight saves prevent mutations or accidental dismissal', async () => {
    let finish;
    let calls = 0;
    const { seo, nodes } = fixture({ request: () => { calls++; return new Promise(resolve => { finish = resolve; }); } });
    seo.render({});
    await seo.save();
    assert.equal(calls, 0);
    seo.setAccess(true);
    nodes['seo-dialog'].showModal();
    const pending = seo.save();
    let prevented = false;
    nodes['seo-dialog'].events.cancel({ preventDefault() { prevented = true; } });
    assert.equal(prevented, true);
    assert.equal(nodes['seo-dialog'].open, true);
    assert.equal(nodes['seo-close'].disabled, true);
    await seo.save();
    assert.equal(calls, 1);
    finish({ seo: {} });
    await pending;
    nodes['seo-dialog'].events.cancel({ preventDefault() {} });
    assert.equal(nodes['seo-dialog'].open, false);
});

test('head preview is escaped text with proper name/property attributes', () => {
    const output = headPreview({ description: '"><script> &', ogSiteName: 'Website' });
    assert.match(output, /name="description" content="&quot;&gt;&lt;script&gt; &amp;"/);
    assert.match(output, /property="og:site_name"/);
    assert.equal(headPreview({}), '');
    assert.equal(source.includes('innerHTML ='), false);
});

test('preview includes title templates, website identity, publisher and saved image metadata', () => {
    const output = headPreview({ titleTemplate: '{Seitentitel} – {Website-Name}', websiteName: 'Example',
        websiteAlternateName: 'EX', publisherName: 'Example GmbH', previewAlt: 'Unser Team' },
    { defaultTitle: 'Startseite', origin: 'https://example.com', seoMedia: { preview: { url: '/media/preview/file' }, logo: { url: '/media/logo/file' } } });
    assert.match(output, /<title>Startseite – Example<\/title>/);
    assert.match(output, /"@type": "WebSite"/);
    assert.match(output, /"alternateName": "EX"/);
    assert.match(output, /"@type": "Organization"/);
    assert.match(output, /"logo": "https:\/\/example.com\/media\/logo\/file"/);
    assert.match(output, /property="og:image" content="https:\/\/example.com\/media\/preview\/file"/);
    assert.match(output, /property="og:image:alt" content="Unser Team"/);
    assert.match(output, /name="twitter:image:alt"/);
});

test('JSON-LD preview escapes script closings and explains missing dependent values', () => {
    const output = headPreview({ websiteName: '</script><script>alert(1)</script>' });
    assert.equal(output.includes('</script><script>'), false);
    assert.match(output, /\\u003C\/script\\u003E/);
    assert.match(previewNotes({ websiteAlternateName: 'EX', previewAlt: 'Team' }, {}), /WEBSITE_ORIGIN/);
    assert.match(previewNotes({ websiteAlternateName: 'EX', previewAlt: 'Team' }, {}), /Kurzname benötigt/);
    assert.match(previewNotes({ websiteAlternateName: 'EX', previewAlt: 'Team' }, {}), /gespeicherten Vorschaubild/);
});

test('unsaved replacement and removal do not preview stale images; translated drafts update output', () => {
    const { seo, nodes } = fixture({});
    seo.configure({ seoMedia: { preview: { url: '/media/old/file' } } });
    seo.render({ description: 'General', translations: { 'en-GB': { description: 'English' } } });
    assert.match(nodes['seo-tags'].textContent, /og:image/);
    nodes['seo-remove-preview'].checked = true;
    nodes['seo-remove-preview'].events.change();
    assert.equal(nodes['seo-tags'].textContent.includes('og:image'), false);
    nodes['seo-locale'].value = 'en-GB';
    nodes['seo-locale'].events.change();
    assert.match(nodes['seo-tags'].textContent, /content="English"/);
    assert.match(nodes['seo-preview-notes'].textContent, /Speichern eine URL/);
});

test('locale switching retains translated drafts, general fallbacks and global publisher fields', () => {
    const { seo, nodes } = fixture({});
    seo.render({ description: 'Deutsch', publisherName: 'Publisher', translations: { 'en-GB': { description: 'English' } } });
    nodes['seo-locale'].value = 'en-GB';
    nodes['seo-locale'].events.change();
    assert.equal(nodes['seo-description-field'].value, 'English');
    nodes['seo-description-field'].value = 'English draft';
    nodes['seo-locale'].value = '';
    nodes['seo-locale'].events.change();
    assert.equal(nodes['seo-description-field'].value, 'Deutsch');
    assert.equal(seo.values().translations['en-GB'].description, 'English draft');
    assert.equal(nodes['seo-publisher-name'].value, 'Publisher');
});

test('media mutations use multipart with JSON metadata and independent removal flags', () => {
    const { seo, nodes } = fixture({});
    seo.render({ description: 'Draft' });
    nodes['seo-remove-preview'].checked = true;
    const body = seo.payload();
    assert.ok(body instanceof FormData);
    assert.equal(JSON.parse(body.get('seo')).description, 'Draft');
    assert.equal(body.get('removePreview'), '1');
    assert.equal(body.get('removeLogo'), '0');
});

test('empty PHP translation arrays become keyed objects before adding a locale', () => {
    const { seo, nodes } = fixture({});
    seo.render({ description: 'General', translations: [] });
    nodes['seo-locale'].value = 'en-GB';
    nodes['seo-locale'].events.change();
    nodes['seo-description-field'].value = 'English';
    assert.equal(JSON.parse(JSON.stringify(seo.payload())).translations['en-GB'].description, 'English');
});

test('dialog uses native semantics, visible labels and token-driven responsive styling', async () => {
    const html = await readFile(new URL('../templates/dashboard/seo.php', import.meta.url), 'utf8');
    const css = await readFile(new URL('../public/assets/css/dashboard.css', import.meta.url), 'utf8');
    assert.match(html, /<dialog[^>]+aria-labelledby="seo-title"/);
    assert.match(html, /label for="seo-description-field"/);
    assert.equal(html.includes('style="'), false);
    assert.match(css, /height: 100dvh/);
    assert.match(css, /max-width: var\(--dialog-max\)/);
});
