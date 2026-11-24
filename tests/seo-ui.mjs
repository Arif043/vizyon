import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
const source = await readFile(new URL('../public/assets/js/dashboard/seo.js', import.meta.url), 'utf8');
const validationSource = await readFile(new URL('../public/assets/js/dashboard/seo-validation.js', import.meta.url), 'utf8');

const { SeoSettings, headPreview } = await import('../public/assets/js/dashboard/seo.js');
const { previewNotes } = await import('../public/assets/js/dashboard/seo-preview.js');
function uiNode() {
    return { hidden: true, value: '', textContent: '', open: false, events: {}, attributes: {}, children: [],
        addEventListener(name, listener) { const previous = this.events[name]; this.events[name] = event => { previous?.(event); listener(event); }; }, focus() { this.focused = true; },
        setAttribute(name, value) { this.attributes[name] = value; }, getAttribute(name) { return this.attributes[name] || ''; },
        removeAttribute(name) { delete this.attributes[name]; }, reportValidity() { return true; },
        dispatchEvent(event) { this.events[event.type]?.(event); },
        append(...children) { this.children.push(...children); }, replaceChildren(...children) { this.children = children; },
        showModal() { this.open = true; }, close() { this.open = false; this.events.close?.(); } };
}
globalThis.document = { createElement: uiNode };

function fixture(api) {
    const nodes = {};
    const root = { querySelector(selector) {
        const id = selector.slice(1);
        if (!nodes[id]) {
            nodes[id] = uiNode();
            if (['seo-preview', 'seo-logo'].includes(id)) {
                let value = '';
                nodes[id].files = [];
                Object.defineProperty(nodes[id], 'value', { get: () => value, set: next => { value = next; if (!next) nodes[id].files = []; } });
            }
        }
        return nodes[id];
    } };
    return { seo: new SeoSettings(root, api), nodes };
}

test('SEO image pickers show the active saved or selected image instead of an empty native filename', () => {
    const { seo, nodes } = fixture({});
    seo.configure({ seoMedia: { preview: { url: '/media/saved/file' } } });
    assert.equal(nodes['seo-preview-picker-label'].textContent, 'Bild ersetzen');
    assert.match(nodes['seo-preview-selected'].textContent, /Gespeichertes Bild/);
    assert.equal(nodes['seo-preview-empty'].hidden, true);
    assert.equal(nodes['seo-logo-picker-label'].textContent, 'Bild auswählen');
    const file = new File(['new'], 'neues-logo.png', { type: 'image/png' });
    nodes['seo-logo'].files = [file]; nodes['seo-logo'].events.change();
    assert.equal(nodes['seo-logo-picker-label'].textContent, 'Bild ersetzen');
    assert.match(nodes['seo-logo-selected'].textContent, /neues-logo\.png/);
    assert.equal(nodes['seo-logo-empty'].hidden, true);
    assert.equal(nodes['seo-logo-thumbnail'].hidden, false);
});

test('SEO previews switch from local to saved after successful save and retain selection on failure', async () => {
    let fail = true; let submitted;
    const { seo, nodes } = fixture({ request: async (path, payload) => {
        submitted = payload;
        if (fail) throw new Error('Offline');
        return { seo: {}, seoMedia: { preview: { url: '/media/new/file' } } };
    } });
    seo.setAccess(true); seo.render({}); seo.loaded = true;
    const file = new File(['new'], 'preview.png', { type: 'image/png' });
    nodes['seo-preview'].files = [file]; nodes['seo-preview'].events.change();
    const original = nodes['seo-preview-thumbnail'].children[0];
    await seo.save();
    assert.equal(nodes['seo-preview'].files[0], file);
    assert.match(nodes['seo-preview-selected'].textContent, /preview\.png/);
    assert.equal(nodes['seo-preview-thumbnail'].children[0], original);
    fail = false; await seo.retry();
    assert.equal(submitted.get('preview'), file);
    assert.equal(nodes['seo-preview'].files.length, 0);
    assert.equal(nodes['seo-preview-picker-label'].textContent, 'Bild ersetzen');
    assert.match(nodes['seo-preview-selected'].textContent, /Gespeichertes Bild/);
    assert.equal(nodes['seo-preview-thumbnail'].children[0].children[0].src, '/media/new/file');
    nodes['seo-remove-preview'].checked = true; nodes['seo-remove-preview'].events.change();
    assert.equal(nodes['seo-preview-picker-label'].textContent, 'Bild auswählen');
    assert.equal(nodes['seo-preview-thumbnail'].hidden, true);
    assert.equal(nodes['seo-preview-current'].hidden, true);
});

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
    assert.match(headPreview({ titleTemplate: 'Mein freier Titel {Zusatz}' }), /<title>Mein freier Titel \{Zusatz\}<\/title>/);
});

test('sharing tags are automatic and retired account fields have no effect', () => {
    const output = headPreview({ titleTemplate: 'Page', description: 'Description', twitterSite: '@old', twitterCard: 'summary_large_image' });
    assert.match(output, /name="twitter:card" content="summary"/);
    assert.match(output, /name="twitter:title" content="Page"/);
    assert.match(output, /name="twitter:description" content="Description"/);
    assert.equal(output.includes('twitter:site'), false);
    const withImage = headPreview({ titleTemplate: 'Page' }, { seoMedia: { preview: { url: '/media/image/file' } } });
    assert.match(withImage, /name="twitter:card" content="summary_large_image"/);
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

test('blur explains the exact error without stealing focus; correction clears the error', () => {
    const { seo, nodes } = fixture({});
    seo.render({});
    nodes['seo-title-template'].value = 'x'.repeat(301);
    nodes['seo-title-template'].events.blur();
    assert.equal(nodes['seo-title-template'].attributes['aria-invalid'], 'true');
    assert.match(nodes['seo-title-template-error'].textContent, /300/);
    assert.equal(nodes['seo-error']?.focused, undefined);
    nodes['seo-title-template'].value = 'Ein beliebiger Titel';
    nodes['seo-title-template'].events.input();
    assert.equal(nodes['seo-title-template-error'].hidden, true);
    assert.equal(nodes['seo-title-template'].attributes['aria-invalid'], undefined);
});

test('invalid submit focuses a linked summary, blocks the request and preserves drafts', async () => {
    let calls = 0;
    const { seo, nodes } = fixture({ request: async () => { calls++; } });
    seo.setAccess(true);
    seo.render({ titleTemplate: '<b>Invalid</b>', googleVerification: '<meta content="abc">' });
    await seo.save();
    assert.equal(calls, 0);
    assert.equal(nodes['seo-error'].focused, true);
    assert.equal(nodes['seo-retry'].hidden, true);
    assert.equal(nodes['seo-error-links'].children.length, 2);
    assert.equal(nodes['seo-title-template'].value, '<b>Invalid</b>');
    nodes['seo-error-links'].children.map(item => item.children[0]).find(link => link.href === '#seo-title-template').events.click({ preventDefault() {} });
    assert.equal(nodes['seo-title-template'].focused, true);
});

test('server field links switch to the erroneous locale and open collapsed advanced fields', async () => {
    const { seo, nodes } = fixture({});
    seo.render({ description: 'General', translations: { 'en-GB': { titleTemplate: 'Invalid English' } } });
    await seo.error(Object.assign(new Error('Invalid'), { status: 422, fields: { 'translations.en-GB.titleTemplate': 'Missing token' } }));
    nodes['seo-error-links'].children[0].children[0].events.click({ preventDefault() {} });
    assert.equal(seo.locale, 'en-GB');
    assert.equal(nodes['seo-title-template'].value, 'Invalid English');
    assert.equal(nodes['seo-title-template-error'].hidden, false);
    const details = {};
    nodes['seo-google-verification'].closest = () => details;
    await seo.error(Object.assign(new Error('Invalid'), { status: 422, fields: { googleVerification: 'Only code, no HTML' } }));
    nodes['seo-error-links'].children[0].children[0].events.click({ preventDefault() {} });
    assert.equal(details.open, true);
    assert.equal(nodes['seo-google-verification'].focused, true);
});

test('file size checks happen before uploading and network errors still offer retry', async () => {
    const { seo, nodes } = fixture({});
    seo.render({});
    nodes['seo-preview'].files = [{ size: 21 * 1024 * 1024, type: 'image/png' }];
    nodes['seo-preview'].events.change();
    assert.match(nodes['seo-preview-error'].textContent, /20 MB/);
    await seo.error(new Error('Offline'));
    assert.equal(nodes['seo-retry'].hidden, false);
});

test('dialog uses native semantics, visible labels and token-driven responsive styling', async () => {
    const html = await readFile(new URL('../templates/dashboard/seo.php', import.meta.url), 'utf8');
    const css = await readFile(new URL('../resources/css/dashboard.css', import.meta.url), 'utf8');
    assert.match(html, /<dialog[^>]+aria-labelledby="seo-title"/);
    assert.match(html, /label for="seo-description-field"/);
    assert.equal(html.includes('seo-twitter'), false);
    assert.equal(validationSource.includes('twitterCard'), false);
    assert.equal(validationSource.includes('twitterSite'), false);
    assert.equal(html.includes('style="'), false);
    assert.match(css, /height: 100dvh/);
    assert.match(css, /max-width: var\(--dialog-max\)/);
});

test('saved images get a context-dependent remove control instead of a permanent checkbox', () => {
    const { seo, nodes } = fixture({});
    seo.admin = true;
    seo.configure({ seoMedia: {} });
    assert.equal(nodes['seo-preview-remove'].hidden, true, 'nothing to remove without a saved image');
    seo.configure({ seoMedia: { preview: { url: '/media/saved/file' } } });
    const remove = nodes['seo-preview-remove'];
    assert.equal(remove.hidden, false); assert.equal(remove.textContent, 'Bild entfernen');
    remove.events.click();
    assert.equal(nodes['seo-remove-preview'].checked, true);
    assert.equal(remove.textContent, 'Entfernen rückgängig');
    assert.match(nodes['seo-preview-selected'].textContent, /beim Speichern entfernt/);
    assert.equal(nodes['seo-preview-thumbnail'].hidden, true);
    assert.equal(seo.payload().get('removePreview'), '1');
    remove.events.click();
    assert.equal(nodes['seo-remove-preview'].checked, false);
    assert.equal(remove.textContent, 'Bild entfernen');
    assert.match(nodes['seo-preview-selected'].textContent, /Gespeichertes Bild/);
});

test('a new selection can be discarded, restoring the saved image and clearing a pending removal', () => {
    const { seo, nodes } = fixture({});
    seo.admin = true;
    seo.configure({ seoMedia: { logo: { url: '/media/logo/file' } } });
    nodes['seo-logo-remove'].events.click();
    nodes['seo-logo'].files = [new File(['x'], 'neu.png', { type: 'image/png' })]; nodes['seo-logo'].events.change();
    assert.equal(nodes['seo-remove-logo'].checked, false, 'choosing a file cancels the removal');
    assert.equal(nodes['seo-logo-remove'].textContent, 'Auswahl verwerfen');
    nodes['seo-logo-remove'].events.click();
    assert.equal(nodes['seo-logo'].files.length, 0);
    assert.equal(nodes['seo-logo-remove'].textContent, 'Bild entfernen');
    assert.match(nodes['seo-logo-selected'].textContent, /Gespeichertes Bild/);
});

test('readers cannot trigger removal', () => {
    const { seo, nodes } = fixture({});
    seo.admin = false;
    seo.configure({ seoMedia: { preview: { url: '/media/saved/file' } } });
    assert.equal(nodes['seo-preview-remove'].disabled, true);
    nodes['seo-preview-remove'].events.click();
    assert.equal(nodes['seo-remove-preview'].checked, undefined);
});

test('templates keep removal state out of view and offer no checkbox label', async () => {
    for (const name of ['seo-identity', 'general']) {
        const html = await readFile(new URL(`../templates/dashboard/${name}.php`, import.meta.url), 'utf8');
        assert.doesNotMatch(html, /<label[^>]*>\s*<input[^>]*type="checkbox"[^>]*>[^<]*entfernen/);
        assert.match(html, /class="button button-secondary media-remove"[^\n]*hidden>(Bild|Favicon) entfernen</);
        assert.doesNotMatch(html, /Datei (auswählen|ersetzen)/);
        assert.match(html, /type="checkbox" hidden>/);
    }
});
