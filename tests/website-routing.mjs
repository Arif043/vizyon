import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
const source = await readFile(new URL('../public/assets/js/website/routing.js', import.meta.url), 'utf8');
const { WebsiteRouter } = await import(`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`);
const languages = [{ locale: 'de-DE', prefix: 'de' }, { locale: 'en-GB', prefix: 'en' }];
const pages = { home: { paths: { 'de-DE': '/', 'en-GB': '/' } },
    services: { paths: { 'de-DE': '/leistungen', 'en-GB': '/services' } },
    german_only: { paths: { 'de-DE': '/nur-deutsch' } } };
const policy = multiple => ({ defaultLocale: 'de-DE', languages: multiple ? languages : languages.slice(0, 1) });

test('one language produces unprefixed canonical URLs and redirects old prefixes', () => {
    const router = new WebsiteRouter(policy(false), pages);
    assert.equal(router.url('services'), '/leistungen');
    assert.equal(router.url('home'), '/');
    assert.deepEqual(router.resolve('/de/leistungen'), { pageKey: 'services', locale: 'de-DE', canonicalPath: '/leistungen', redirectStatus: 301 });
    assert.equal(router.resolve('/leistungen').redirectStatus, null);
});
test('multiple languages resolve page identity and translated slugs', () => {
    const router = new WebsiteRouter(policy(true), pages);
    assert.equal(router.url('services'), '/de/leistungen');
    assert.equal(router.url('services', 'en-GB'), '/en/services');
    assert.equal(router.resolve('/en/services').pageKey, 'services');
    assert.equal(router.resolve('/leistungen').canonicalPath, '/de/leistungen');
    assert.equal(router.resolve('/').canonicalPath, '/de/');
    assert.equal(router.resolve('/en').canonicalPath, '/en/');
});
test('missing translations never fall back to the wrong language', () => {
    const router = new WebsiteRouter(policy(true), pages);
    assert.equal(router.resolve('/en/nur-deutsch'), null);
    assert.equal(router.resolve('/en/leistungen'), null);
    assert.equal(router.resolve('/login'), null);
    assert.throws(() => router.url('german_only', 'en-GB'));
});
test('unsafe, duplicate and ambiguous paths fail explicitly', () => {
    const router = new WebsiteRouter(policy(true), pages);
    for (const path of ['//evil.example', '/%2e%2e/foo', '/de/../foo', '/services?x=1', '/foo#bar']) assert.throws(() => router.resolve(path));
    assert.throws(() => new WebsiteRouter(policy(true), { a: { path: '/same' }, b: { path: '/same' } }));
    assert.throws(() => new WebsiteRouter(policy(false), { home: { path: '/' }, collision: { path: '/de' } }));
});

test('CMS and infrastructure namespaces cannot be used by website definitions', () => {
    for (const path of ['/admin', '/admin/users', '/api/v1/test', '/assets/css', '/media/icon', '/health', '/login', '/register']) {
        for (const multilingual of [true, false]) {
            assert.throws(() => new WebsiteRouter(policy(multilingual), { collision: { path } }));
        }
        assert.throws(() => new WebsiteRouter({ languages: [], defaultLocale: null }, { collision: { paths: { 'de-DE': path } } }));
    }
    assert.equal(new WebsiteRouter(policy(false), { allowed: { path: '/administrator' } }).url('allowed'), '/administrator');
});
