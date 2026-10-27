import assert from 'node:assert/strict';
import { writeFile } from 'node:fs/promises';
import { join } from 'node:path';

/** Verifies the integrated password dialog using only synthetic in-memory API responses. */
export async function passwordChecks({ call, evaluate, wait, fixture, root }) {
    await evaluate('document.getElementById("seo-close").click()');
    for (const width of [320, 375, 768, 1440]) {
        await call('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: false });
        await evaluate('document.getElementById("password-open").click()');
        const metrics = await evaluate(`(() => {const dialog=document.getElementById('password-dialog'); const r=id=>document.getElementById(id).getBoundingClientRect();
            return {open:dialog.open,focus:document.activeElement.id,overflow:dialog.scrollWidth>dialog.clientWidth+1||document.documentElement.scrollWidth>innerWidth+1,
                touch:r('password-save').height,sameRow:Math.abs(r('password-close').top-r('password-save').top)<1,
                equalWidth:Math.abs(r('password-close').width-r('password-save').width)<1};})()`);
        assert.ok(metrics.touch >= 48); delete metrics.touch;
        assert.deepEqual(metrics, { open: true, focus: 'password-title', overflow: false, sameRow: true, equalWidth: true });
        await evaluate(`document.getElementById('password-password').value='new-password-fixture'; document.getElementById('password-password').dispatchEvent(new Event('input',{bubbles:true})); document.getElementById('password-password-toggle').click()`);
        assert.equal(await evaluate('document.getElementById("password-password").type'), 'text');
        if (width === 375) {
            const screenshot = await call('Page.captureScreenshot', { format: 'png' });
            await writeFile(join(root, 'var/ui-tests/password-self-375.png'), Buffer.from(screenshot.data, 'base64'));
        }
        await call('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
        await call('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
        await wait('!document.getElementById("password-dialog").open');
        await wait('document.activeElement.id === "password-open"');
        assert.equal(await evaluate('document.getElementById("password-password").value'), '');
        assert.equal(await evaluate('document.activeElement.id'), 'password-open');
    }
    await evaluate('document.getElementById("password-open").click(); document.getElementById("password-save").click()');
    assert.equal(fixture.requests.length, 0); assert.equal(await evaluate('document.getElementById("password-password").getAttribute("aria-invalid")'), 'true');
    fixture.fail = true;
    await evaluate(`document.getElementById('password-password').value='new-password-fixture'; document.getElementById('password-currentPassword').value='old-password-fixture'; document.getElementById('password-save').click()`);
    await wait('document.getElementById("password-loading").hidden && !document.getElementById("password-error").hidden');
    assert.equal(await evaluate('document.getElementById("password-currentPassword").getAttribute("aria-invalid")'), 'true');
    assert.equal(await evaluate('document.getElementById("password-password").value'), 'new-password-fixture');
    fixture.fail = false; fixture.hold = true;
    await evaluate('document.getElementById("password-retry").click()');
    await wait('!document.getElementById("password-loading").hidden');
    assert.equal(await evaluate('document.getElementById("password-close").disabled'), true);
    await evaluate(`window.passwordEvents=[];document.getElementById('password-dialog').addEventListener('cancel',event=>window.passwordEvents.push({cancelable:event.cancelable,prevented:event.defaultPrevented}));`);
    await call('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
    await call('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
    assert.equal(await evaluate('document.getElementById("password-dialog").open'), true, JSON.stringify(await evaluate('({events:passwordEvents,disabled:document.getElementById("password-close").disabled})')));
    for (let attempt = 0; !fixture.finish && attempt < 50; attempt++) await new Promise(resolve => setTimeout(resolve, 25));
    assert.ok(fixture.finish); fixture.hold = false; fixture.finish();
    await wait('!document.getElementById("password-dialog").open');
    assert.equal(await evaluate('document.getElementById("password-password").value'), '');
    await wait('document.querySelector("[data-snackbar-message]").textContent.includes("Passwort geändert.")');
    await evaluate('document.querySelector("a[data-area=users]").click()');
    await wait('document.querySelectorAll("#users-list form").length === 2');
    for (const width of [320, 375, 768, 1440]) {
        await call('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: false });
        assert.equal(await evaluate('document.documentElement.scrollWidth>innerWidth+1'), false);
    }
    await call('Emulation.setDeviceMetricsOverride', { width: 375, height: 900, deviceScaleFactor: 1, mobile: false });
    await evaluate(`document.querySelector('#users-list form[data-user-id="2"] button[data-action=password]').click()`);
    assert.equal(await evaluate('document.getElementById("password-currentPassword-field").hidden'), true);
    const screenshot = await call('Page.captureScreenshot', { format: 'png' });
    await writeFile(join(root, 'var/ui-tests/password-admin-375.png'), Buffer.from(screenshot.data, 'base64'));
    await evaluate(`document.getElementById('password-password').value='admin-reset-fixture'; document.getElementById('password-save').click()`);
    await wait('!document.getElementById("password-dialog").open');
    const request = fixture.requests.at(-1);
    assert.equal(request.path, '/api/v1/admin/users/2/password');
    assert.deepEqual(request.body, { password: 'admin-reset-fixture' }); assert.equal(request.csrf, 'rotated-password-csrf');
    console.log('Password dialog: self/admin actions, 320–1440px layout, visibility, keyboard, errors, busy state, CSRF rotation and sensitive-field clearing passed.');
}
