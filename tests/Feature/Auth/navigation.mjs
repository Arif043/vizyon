import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const source = await readFile(new URL('../../../public/assets/js/auth/navigation.js', import.meta.url), 'utf8');
const { installNavigation } = await import(`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`);
const registrationSource = await readFile(new URL('../../../public/assets/js/auth/registration.js', import.meta.url), 'utf8');
const { presentSession } = await import(`data:text/javascript;base64,${Buffer.from(registrationSource).toString('base64')}`);

test('a fresh installation immediately displays first-admin registration', () => {
    const elements = { 'page-intro': {}, 'submit-button': { firstChild: {} }, 'form-caption': {}, 'group-field': {}, 'user-group': {} };
    let visible = false;
    const view = {
        showForm() { visible = true; },
        get(id) { return elements[id]; },
        empty() { assert.fail('First registration must not require extra deployment configuration.'); },
    };
    presentSession(view, { user: null, registration: { setupAvailable: true } }, 'register', '');
    assert.equal(visible, true);
    assert.equal(elements['group-field'].hidden, true);
    assert.equal(elements['user-group'].disabled, true);
    assert.equal(elements['submit-button'].firstChild.textContent, 'Administrator registrieren');
});

test('public registration remains closed after setup; admins can add regular users', () => {
    let empty;
    const elements = { 'page-intro': {}, 'submit-button': { firstChild: {} }, 'form-caption': {}, 'group-field': {}, 'user-group': {} };
    const view = { empty(...args) { empty = args; }, showForm() {}, get(id) { return elements[id]; } };
    presentSession(view, { user: null, registration: { setupAvailable: false } }, 'register', '/cms');
    assert.equal(empty[0], 'Die Registrierung ist geschlossen');
    assert.equal(empty[3], '/cms/login');
    presentSession(view, { user: { admin: true }, registration: { setupAvailable: false } }, 'register', '/cms');
    assert.equal(elements['submit-button'].firstChild.textContent, 'Benutzer anlegen');
    assert.equal(elements['form-caption'].textContent, 'Die ausgewählte Gruppe bestimmt den Zugriff.');
    assert.equal(elements['group-field'].hidden, false);
    assert.equal(elements['user-group'].disabled, false);
});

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
    assert.deepEqual(app.navigations, ['register', 'login']);
    assert.equal(app.click('/cms/').defaultPrevented, undefined, 'The CMS homepage is not an auth view.');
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
