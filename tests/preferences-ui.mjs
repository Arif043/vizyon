import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { Presentation } from '../public/assets/js/dashboard/presentation.js';
import { SocialProfiles } from '../public/assets/js/dashboard/social-profiles.js';

import { SettingsSection } from '../public/assets/js/dashboard/settings-section.js';

function node(id = '') {
    return { id, hidden: true, value: '', open: false, dataset: {}, attributes: {}, events: {}, children: [],
        get options() { return this.children; }, get selectedOptions() { return this.children.filter(option => option.selected); },
        addEventListener(name, callback) { this.events[name] = callback; },
        setAttribute(name, value) { this.attributes[name] = value; },
        removeAttribute(name) { delete this.attributes[name]; },
        focus() { this.focused = true; }, reportValidity() { return true; },
        showModal() { this.open = true; }, close() { this.open = false; this.events.close?.(); },
        append(value) { this.children.push(value); }, replaceChildren(...values) { this.children = values; } };
}
globalThis.document = { createElement: () => node() };

function fixture(Class, api) {
    const nodes = {};
    const fields = ['language', 'timezone', 'dateFormat', 'timeFormat'].map(key => {
        const item = nodes[`presentation-${key}`] = node(`presentation-${key}`);
        item.dataset.field = key;
        return item;
    });
    const root = { querySelector(selector) { return nodes[selector.slice(1)] ??= node(selector.slice(1)); },
        querySelectorAll() { return fields; }, setAttribute() {} };
    const section = Class === Presentation ? new Class(root, api) : new Class(root, api, 'presentation', '/save');
    if (Class === Presentation) section.languages.fill({ 'de-DE': 'Deutsch', 'en-GB': 'English' });
    return { section, nodes, fields };
}

test('independent sections expose loading, empty, errors with retry and successful data', async () => {
    let finish;
    const { section, nodes } = fixture(Presentation, { request: () => new Promise(resolve => { finish = resolve; }) });
    section.read = () => new Promise(resolve => { finish = resolve; });
    section.setAccess(true);
    const pending = section.open();
    assert.equal(nodes['presentation-dialog'].open, true);
    assert.equal(nodes['presentation-loading'].hidden, false);
    assert.equal(nodes['presentation-fields'].disabled, true);
    finish({ presentation: { language: null, timezone: null, dateFormat: null, timeFormat: null } });
    await pending;
    assert.equal(nodes['presentation-empty'].hidden, false);
    assert.equal(nodes['presentation-form'].hidden, false);
    section.read = async () => { throw new Error('Offline'); };
    await section.load(true);
    assert.equal(nodes['presentation-error'].hidden, false);
    assert.equal(nodes['presentation-error'].focused, true);
    section.read = async () => ({ presentation: { language: 'de-DE' } });
    await section.retry();
    assert.equal(nodes['presentation-error'].hidden, true);
    assert.equal(nodes['presentation-empty'].hidden, true);
});

test('presentation choices come from the server and readonly forms cannot submit', async () => {
    const calls = [];
    const { section, nodes } = fixture(Presentation, { request: async path => {
        calls.push(path);
        return path.endsWith('options') ? { language: { 'de-DE': 'Deutsch' } } : { presentation: { language: null } };
    } });
    await section.load();
    assert.equal(nodes['presentation-language'].children[0].value, '');
    assert.equal(nodes['presentation-languages-options'].children[0].children[0].value, 'de-DE');
    assert.equal(nodes['presentation-languages-options'].children[0].children[0].type, 'checkbox');
    assert.equal(nodes['presentation-fields'].disabled, true);
    await section.save();
    assert.equal(calls.length, 2);
});

test('save retains drafts and links field errors; retry only posts the selected section', async () => {
    let submitted;
    const { section, nodes } = fixture(Presentation, { request: async (path, payload) => {
        submitted = { path, payload };
        throw Object.assign(new Error('Invalid choice'), { fields: { timezone: 'Bitte Zeitzone prüfen.' } });
    } });
    section.setAccess(true);
    section.loaded = true;
    section.render({ presentation: { language: 'de-DE', timezone: 'Draft', dateFormat: 'iso', timeFormat: '24h' } });
    await section.save();
    assert.equal(submitted.path, '/api/v1/admin/general/presentation');
    assert.deepEqual(Object.keys(submitted.payload), ['language', 'timezone', 'dateFormat', 'timeFormat', 'languages']);
    assert.equal(nodes['presentation-timezone'].value, 'Draft');
    assert.equal(nodes['presentation-timezone'].attributes['aria-invalid'], 'true');
    assert.equal(nodes['presentation-timezone-error'].hidden, false);
    assert.equal(nodes['presentation-error-links'].children.length, 1);
    section.api.request = async () => ({ presentation: { ...submitted.payload, timezone: 'Europe/Berlin' } });
    await section.retry();
    assert.equal(nodes['presentation-success'].hidden, false);
    assert.equal(nodes['presentation-timezone'].attributes['aria-invalid'], undefined);
});

test('language checkboxes drive the default language and the payload', () => {
    const { section, nodes } = fixture(Presentation, {});
    section.render({ presentation: { languages: ['en-GB'], language: 'en-GB' } });
    assert.deepEqual(section.languages.value(), ['en-GB']);
    assert.deepEqual(nodes['presentation-language'].children.map(option => option.value), ['', 'en-GB']);
    section.languages.boxes[0].input.checked = true;
    section.languages.boxes[0].input.events.change();
    assert.deepEqual(nodes['presentation-language'].children.map(option => option.value), ['', 'de-DE', 'en-GB']);
    assert.equal(nodes['presentation-language'].value, 'en-GB');
    assert.deepEqual(section.payload().languages, ['de-DE', 'en-GB']);
});

test('busy writes prevent duplicate submissions and recover from expired CSRF', async () => {
    let finish;
    let calls = 0;
    const { section, nodes } = fixture(Presentation, { request: () => { calls++; return new Promise(resolve => { finish = resolve; }); } });
    section.setAccess(true);
    section.loaded = true;
    const pending = section.save();
    await section.save();
    assert.equal(calls, 1);
    finish({ presentation: {} });
    await pending;
    let refreshed = false;
    section.api = { request: async () => { throw Object.assign(new Error('CSRF'), { status: 403, code: 'invalid_csrf_token' }); },
        session: async () => { refreshed = true; } };
    await section.save();
    assert.equal(refreshed, true);
    assert.equal(nodes['presentation-fields'].disabled, false);
    assert.equal(section.admin, true);
});

test('profile payloads preserve IDs and list order, without SEO or title fields', () => {
    const profile = (id, label) => ({ dataset: { id }, querySelector: selector => ({ value: selector.includes('label') ? label : 'https://example.com' }) });
    const social = Object.create(SocialProfiles.prototype);
    social.get = () => ({ children: [profile('second', 'YouTube'), profile('first', 'Instagram')] });
    assert.deepEqual(social.payload().profiles.map(item => item.id), ['second', 'first']);
    assert.deepEqual(Object.keys(social.payload()), ['profiles']);
});

test('stale profiles have an explicit reload action instead of endless save retries', async () => {
    const { section, nodes } = fixture(SettingsSection, {});
    await section.error(Object.assign(new Error('Changed'), { code: 'profiles_changed' }));
    assert.equal(nodes['presentation-retry'].textContent, 'Liste neu laden');
    assert.equal(section.reloadConflict, true);
    let reloaded = false;
    section.load = async force => { reloaded = force; };
    await section.retry();
    assert.equal(reloaded, true);
});

test('templates provide labels, native controls, retry, empty and success states without inline styles', async () => {
    const html = await readFile(new URL('../templates/dashboard/preferences.php', import.meta.url), 'utf8');
    assert.match(html, /<section/);
    assert.match(html, /data-label="url"/);
    assert.match(html, /type="url"/);
    assert.match(html, /role="alert" tabindex="-1"/);
    assert.match(html, /social-empty/);
    assert.match(html, /presentation-empty/);
    assert.match(html, /<dialog/);
    assert.match(html, /class="settings-row-link" href="#general\/<\?= \$key \?>"/);
    assert.match(html, /data-page aria-labelledby/);
    assert.match(html, /preferences-dialog/);
    assert.equal(html.includes('style="'), false);
    assert.doesNotMatch(html, /multiple size|Strg/);
    assert.match(html, /<legend>Unterstützte Website-Sprachen<\/legend>/);
    const css = await readFile(new URL('../resources/css/dashboard.css', import.meta.url), 'utf8');
    assert.match(css, /height: fit-content/);
});

test('closing and reopening preserves drafts and restores trigger focus without refetching', async () => {
    let calls = 0;
    const { section, nodes } = fixture(Presentation, {});
    section.read = async () => { calls++; return { presentation: { language: 'de-DE' } }; };
    await section.open();
    nodes['presentation-timezone'].value = 'Draft';
    section.close();
    assert.equal(nodes['presentation-dialog'].open, false);
    assert.equal(nodes['presentation-open'].focused, true);
    await section.open();
    assert.equal(calls, 1);
    assert.equal(nodes['presentation-timezone'].value, 'Draft');
});

test('saving blocks close and Escape until the request completes', async () => {
    let finish;
    const { section, nodes } = fixture(Presentation, { request: () => new Promise(resolve => { finish = resolve; }) });
    section.loaded = true;
    section.setAccess(true);
    await section.open();
    const pending = section.save();
    assert.equal(nodes['presentation-close'].disabled, true);
    let prevented = false;
    nodes['presentation-dialog'].events.cancel({ preventDefault() { prevented = true; } });
    assert.equal(prevented, true);
    assert.equal(nodes['presentation-dialog'].open, true);
    finish({ presentation: {} });
    await pending;
    assert.equal(nodes['presentation-close'].disabled, false);
    section.close();
    assert.equal(nodes['presentation-dialog'].open, false);
});
