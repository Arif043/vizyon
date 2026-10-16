import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const source = await readFile(new URL('../public/assets/js/dashboard/page.js', import.meta.url), 'utf8');
const load = source.slice(source.indexOf('    async function load() {'), source.indexOf('    async function logout() {'));
const createLoad = new Function('run', 'api', 'guest', 'showAccount', 'window', `${load}\nreturn load;`);

test('fresh dashboard navigates to setup without loading protected data, including base paths', async () => {
    for (const basePath of ['', '/cms']) {
        const events = [];
        const action = createLoad(async operation => operation(), {
            basePath, session: async () => ({ user: null, registration: { setupAvailable: true } }),
            request: async () => assert.fail('Must not load protected data before setup'),
        }, () => assert.fail('Must not display the ordinary guest view'), () => assert.fail('Must not render an account'),
        { location: { replace: path => events.push(path) } });
        await action();
        assert.deepEqual(events, [`${basePath}/admin/register`]);
    }
});

test('completed installations keep the ordinary guest flow', async () => {
    let guest = false;
    const action = createLoad(async operation => operation(), {
        session: async () => ({ user: null, registration: { setupAvailable: false } }),
    }, () => { guest = true; }, () => assert.fail(), { location: { replace: () => assert.fail() } });
    await action();
    assert.equal(guest, true);
});
