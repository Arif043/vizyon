import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const source = await readFile(new URL('../../../public/assets/js/auth/navigation.js', import.meta.url), 'utf8');
const { installNavigation } = await import(`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`);

function fixture(basePath = '') {
    const handlers = {};
    const navigations = [];
    const entries = [];
    const browser = {
        location: new URL(`https://cms.example${basePath}/login`),
        history: { pushState(state, title, href) { entries.push(href); browser.location = new URL(href); } },
        addEventListener(name, callback) { handlers[name] = callback; },
    };
    const page = { addEventListener(name, callback) { handlers[name] = callback; } };
    installNavigation(basePath, mode => navigations.push(mode), browser, page);
    const click = (path, properties = {}, attributes = {}) => {
        const link = { href: new URL(path, browser.location.href).href, target: '',
            hasAttribute: name => name in attributes, ...attributes };
        const event = { button: 0, target: { closest: () => link },
            preventDefault() { this.defaultPrevented = true; }, ...properties };
        handlers.click(event);
        return event;
    };
    return { browser, handlers, navigations, entries, click };
}

test('auth links update history and views without a document request', () => {
    const app = fixture();
    assert.equal(app.click('/register').defaultPrevented, true);
    assert.deepEqual(app.navigations, ['register']);
    assert.equal(app.browser.location.pathname, '/register');
    app.click('/register');
    assert.equal(app.entries.length, 1, 'same-route actions refresh through AJAX without duplicating history');
    app.click('/login');
    assert.deepEqual(app.navigations, ['register', 'register', 'login']);
});

test('back/forward and deployment base paths use the matching view', () => {
    const app = fixture('/cms');
    app.click('/cms/register');
    app.browser.location = new URL('https://cms.example/cms/login');
    app.handlers.popstate();
    app.browser.location = new URL('https://cms.example/cms/');
    app.handlers.popstate();
    assert.deepEqual(app.navigations, ['register', 'login', 'login']);
    assert.equal(app.click('/login').defaultPrevented, undefined);
});

test('modified clicks, unrelated links, downloads and new tabs remain native', () => {
    const app = fixture();
    for (const properties of [{ ctrlKey: true }, { metaKey: true }, { shiftKey: true },
        { altKey: true }, { button: 1 }, { defaultPrevented: true }]) {
        const event = app.click('/register', properties);
        assert.equal(event.defaultPrevented, properties.defaultPrevented);
    }
    for (const path of ['https://external.example/register', '/health', '/login#main', '/register?other=true']) {
        assert.equal(app.click(path).defaultPrevented, undefined);
    }
    assert.equal(app.click('/register', {}, { target: '_blank' }).defaultPrevented, undefined);
    assert.equal(app.click('/register', {}, { download: '' }).defaultPrevented, undefined);
    app.handlers.click({ target: { closest: () => null } });
    assert.deepEqual(app.navigations, []);
});
