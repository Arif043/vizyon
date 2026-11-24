import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { seoTags, renderTag, fieldValue, tagInfo, attachTagInfo } from '../public/assets/js/dashboard/tag-info.js';
import { fields } from '../public/assets/js/dashboard/seo-validation.js';
import { fixture, detail, definition } from './Feature/Content/ui-fixture.mjs';

/** Minimal DOM: enough tree, attribute and event behavior for the toggletip. */
function element(tag) {
    const listeners = {};
    const item = { tagName: tag.toUpperCase(), children: [], attributes: {}, hidden: false, className: '', id: '', type: '', _text: '',
        classList: { contains: name => item.className.split(' ').includes(name) },
        get textContent() { return this._text + this.children.map(child => child.textContent).join(''); },
        set textContent(value) { this._text = String(value); this.children = []; },
        append(...nodes) { for (const child of nodes) { child.parentElement?.remove?.(child); child.parentElement = this; this.children.push(child); } },
        replaceChildren(...nodes) { this.children = []; this._text = ''; this.append(...nodes); },
        remove(child) { this.children = this.children.filter(node => node !== child); },
        insertBefore(child, anchor) { child.parentElement?.remove?.(child); child.parentElement = this; const index = this.children.indexOf(anchor); this.children.splice(index < 0 ? this.children.length : index, 0, child); },
        after(child) { const parent = this.parentElement; parent.remove(child); child.parentElement = parent; parent.children.splice(parent.children.indexOf(this) + 1, 0, child); },
        get nextSibling() { const siblings = this.parentElement?.children ?? []; return siblings[siblings.indexOf(this) + 1] ?? null; },
        setAttribute(name, value) { this.attributes[name] = String(value); }, getAttribute(name) { return this.attributes[name] ?? null; },
        addEventListener(type, callback) { (listeners[type] ??= []).push(callback); },
        dispatch(type, event = {}) { for (const callback of listeners[type] ?? []) callback({ type, stopPropagation() { this.stopped = true; }, ...event }); } };
    return item;
}
const find = (root, predicate) => predicate(root) ? root : root.children.map(child => find(child, predicate)).find(Boolean);
const codes = panel => panel.children[1].children.map(item => item.textContent);
function setup(key = 'description', value = '') {
    globalThis.document = { createElement: element };
    const wrapper = element('div'); const label = element('label'); label.textContent = 'Meta-Beschreibung';
    const field = element('textarea'); field.id = 'seo-description-field'; field.value = value;
    wrapper.append(label, field);
    return { wrapper, label, field, parts: tagInfo(field, label, key) };
}

const jsonLdOnly = ['websiteName', 'websiteAlternateName', 'publisherName', 'logo'];

test('every tag-writing SEO field has a mapping; JSON-LD-only fields have none', () => {
    for (const key of [...Object.keys(fields), 'preview', 'logo', 'title', 'imageAlt', 'image']) {
        if (jsonLdOnly.includes(key)) assert.equal(seoTags[key], undefined, key); else assert.ok(seoTags[key]?.length, key);
    }
    assert.doesNotMatch(Object.values(seoTags).flat().join('\n'), /ld\+json/);
});

test('mapping covers every field-driven tag SeoHead and SeoSettings render', async () => {
    const sources = await Promise.all(['SeoHead', 'SeoSettings'].map(name =>
        readFile(new URL(`../src/Feature/General/Model/${name}.php`, import.meta.url), 'utf8')));
    const names = new Set();
    for (const source of sources) {
        for (const match of source.matchAll(/'(?:name|property)' => '([a-z:_-]+)'/g)) names.add(match[1]);
        for (const match of source.matchAll(/\['(?:name|property)', '([a-z:_-]+)'\]/g)) names.add(match[1]);
    }
    const contextOnly = ['og:locale', 'og:url'];
    const mapped = Object.values(seoTags).flat().join('\n');
    assert.ok(names.size > 10);
    for (const name of names) if (!contextOnly.includes(name)) assert.match(mapped, new RegExp(`"${name}"`), name);
});

test('tags are filled with the escaped value and lose their content when empty', () => {
    assert.equal(renderTag('<meta name="description" content="{value}">', 'Hallo "Welt" & mehr'), '<meta name="description" content="Hallo &quot;Welt&quot; &amp; mehr">');
    assert.equal(renderTag('<meta name="description" content="{value}">', '  '), '<meta name="description">');
    assert.equal(renderTag('<title>{value}</title>', 'A\nB & <C>'), '<title>A B &amp; &lt;C&gt;</title>');
    assert.equal(fieldValue({ type: 'file', files: [{ name: 'bild.png' }] }), 'bild.png');
    assert.equal(fieldValue({ type: 'file', files: [] }), '');
});

test('toggle exposes its state, names the field and shows tags with the current value', () => {
    const { parts, label, field } = setup('description', 'Gärtnerei am Fluss');
    const [row, panel] = parts;
    const button = row.children[1];
    assert.equal(row.children[0], label);
    assert.equal(button.getAttribute('aria-label'), 'HTML-Tags für „Meta-Beschreibung“');
    assert.equal(button.getAttribute('aria-controls'), 'seo-description-field-tags');
    assert.equal(panel.id, 'seo-description-field-tags');
    assert.equal(panel.hidden, true); assert.equal(button.getAttribute('aria-expanded'), 'false');
    button.dispatch('click');
    assert.equal(panel.hidden, false); assert.equal(button.getAttribute('aria-expanded'), 'true');
    assert.deepEqual(codes(panel), ['<meta name="description" content="Gärtnerei am Fluss">',
        '<meta property="og:description" content="Gärtnerei am Fluss">', '<meta name="twitter:description" content="Gärtnerei am Fluss">']);
    assert.match(panel.children[2].textContent, /^Aktueller Wert: Gärtnerei am Fluss$/);
    field.value = 'Der "Garten"'; field.dispatch('input');
    assert.equal(panel.children[2].textContent, 'Aktueller Wert: Der "Garten"');
    assert.match(codes(panel)[0], /content="Der &quot;Garten&quot;"/);
    field.value = 'Neu'; field.dispatch('input');
    assert.match(codes(panel)[0], /content="Neu"/);
    button.dispatch('click');
    assert.equal(panel.hidden, true); assert.equal(button.getAttribute('aria-expanded'), 'false');
});

test('empty fields say so and value-independent tags are left out', () => {
    const { parts } = setup('preview');
    const [row, panel] = parts; row.children[1].dispatch('click');
    assert.deepEqual(codes(panel), ['<meta property="og:image">', '<meta name="twitter:image">']);
    assert.match(panel.children[2].textContent, /leer – dieses Feld setzt keinen eigenen Inhalt/);
});

test('field values stay text, never markup', () => {
    const { parts } = setup('author', '<img src=x onerror=alert(1)>');
    const [row, panel] = parts; row.children[1].dispatch('click');
    const value = find(panel.children[2], node => node.tagName === 'CODE');
    assert.equal(value.textContent, '<img src=x onerror=alert(1)>');
    assert.equal(value.children.length, 0);
});

test('Escape closes only the panel and stops it from closing the page', () => {
    const { parts } = setup();
    const [row, panel] = parts; const button = row.children[1];
    button.dispatch('click');
    let stopped = false;
    button.dispatch('keydown', { key: 'Escape', stopPropagation() { stopped = true; } });
    assert.equal(panel.hidden, true); assert.equal(stopped, true);
    stopped = false;
    button.dispatch('keydown', { key: 'Escape', stopPropagation() { stopped = true; } });
    assert.equal(stopped, false);
});

test('fields without head output get no toggle', () => {
    assert.equal(setup('locale').parts, null);
    globalThis.document = { createElement: element };
    assert.equal(tagInfo(element('input'), null, 'description'), null);
});

test('attaching wraps the label in place once and puts the panel before the field', () => {
    globalThis.document = { createElement: element };
    const wrapper = element('div'); const label = element('label'); label.textContent = 'Autor';
    const field = element('input'); field.id = 'seo-author'; field.labels = [label];
    wrapper.append(label, field);
    attachTagInfo(field, 'author');
    assert.equal(wrapper.children[0].className, 'field-label-row');
    assert.equal(wrapper.children[1].className, 'tag-info-panel');
    assert.equal(wrapper.children[2], field);
    attachTagInfo(field, 'author');
    assert.equal(wrapper.children.length, 3);
});

test('page SEO fields render the toggle for known override keys only', async () => {
    const seoFields = { description: { ...definition, label: 'Meta-Beschreibung', multiline: true }, custom: { ...definition, label: 'Eigenes Feld' } };
    const { browser, nodes } = fixture(async () => ({ ...detail(), seoFields, values: { title: '', seo: { description: 'Text' }, version: 0 } }));
    await browser.load('#content/home');
    assert.ok(nodes['content-field-seo-description-tags'], 'description gets a panel');
    assert.equal(nodes['content-field-seo-custom-tags'], undefined);
    assert.ok(nodes['content-field-title-tags'], 'page title feeds <title>');
});

test('every general SEO field has a visible, linked description', async () => {
    const { execFileSync } = await import('node:child_process');
    const html = execFileSync('php', ['-r', 'require "templates/dashboard/seo.php";'], { cwd: new URL('..', import.meta.url), encoding: 'utf8' });
    const controls = [...html.matchAll(/<(input|select|textarea)\b[^>]*\bid="(seo-[a-z-]+)"[^>]*>/g)]
        .filter(([tag]) => !/type="checkbox"/.test(tag));
    assert.ok(controls.length >= 12);
    for (const [tag, , id] of controls) {
        const describedBy = /aria-describedby="([^"]+)"/.exec(tag)?.[1] ?? '';
        const hints = describedBy.split(' ').filter(ref => new RegExp(`<p id="${ref}" class="general-hint">[^<]{20,}`).test(html));
        assert.ok(hints.length, `${id} needs a description`);
    }
});
