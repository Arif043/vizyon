import { Campaigns } from '/assets/js/dashboard/campaigns.js';
import { WebsitePopups } from '/assets/js/popups/public.js';

const get = id => document.getElementById(id);
const check = (condition, message) => { if (!condition) throw new Error(message); };
const wait = async condition => { const start = Date.now(); while (!condition()) { if (Date.now() - start > 5000) throw new Error('Timeout: ' + condition); await new Promise(resolve => setTimeout(resolve, 10)); } };
const context = { locale: 'de-DE', canEdit: true, schemaHash: 'fixture', pages: { home: { label: 'Startseite' }, services: { label: 'Leistungen' } }, templates: {
    notice: { label: 'Website-Hinweis', order: 0, defaults: { heading: null, text: null, action: null, image: null }, elements: {
        heading: { type: 'text', label: 'Überschrift', order: 0, required: true }, text: { type: 'text', label: 'Beschreibung', order: 1, multiline: true },
        action: { type: 'link', label: 'Aktionslink', order: 2 }, image: { type: 'image', label: 'Bild', order: 3 }
    } }
} };
let record = null; let approved = null; let fail = null; let writes = 0;
const clone = value => structuredClone(value);
const status = () => approved ? approved.startsAt && Date.parse(approved.startsAt) > Date.now() ? 'scheduled' : approved.endsAt && Date.parse(approved.endsAt) <= Date.now() ? 'expired' : 'active' : 'draft';
const detail = () => ({ ...clone(context), campaign: { ...clone(record), status: status(), published: !!approved, publishedWindow: approved ? { startsAt: approved.startsAt, endsAt: approved.endsAt } : null }, media: [] });
const api = { basePath: '', contentLocale: 'de-DE', request: async (url, payload) => {
    if (fail) throw fail;
    await new Promise(resolve => setTimeout(resolve, 20));
    if (payload) {
        writes++;
        if (url.includes('/delete')) { record = approved = null; return { ...clone(context), campaigns: [] }; }
        if (url.includes('/publish')) approved = clone(record);
        else if (url.includes('/unpublish')) approved = null;
        else record = { ...JSON.parse(payload.get('payload')), id: record?.id || 'a'.repeat(32), version: (record?.version || 0) + 1, hasUnpublishedChanges: !!approved };
        record.version++; return detail();
    }
    return /\/popups\/[a-f0-9]{32}/.test(url) ? detail() : { ...clone(context), campaigns: record ? [detail().campaign] : [] };
} };
const ui = new Campaigns(get('campaigns'), api);
const website = new WebsitePopups(document.querySelector('[data-website-popups]'));
const actualFetch = window.fetch;
window.fetch = async (url, options) => {
    if (!String(url).startsWith('/api/v1/popups')) return actualFetch(url, options);
    const popup = status() === 'active' ? { id: record.id, label: context.templates.notice.label, definitions: context.templates.notice.elements, elements: approved.elements, delay: approved.delay, endsAt: approved.endsAt, media: [] } : null;
    return new Response(JSON.stringify({ data: { popup, serverTime: Date.now() / 1000 } }), { headers: { 'Content-Type': 'application/json' } });
};
function fill(element, value) { element.value = value; element.dispatchEvent(new Event('input', { bubbles: true })); }
function content(text) { const control = [...ui.elements.controls.values()][0]; fill(control.input, text); }
async function seed() {
    fail = null; record = approved = null;
    await ui.load('#popups/new'); fill(ui.get('name'), 'Sommeraktion'); content('Ein Hinweis für unsere Besucher');
    fill(ui.get('startsAt'), ''); fill(ui.get('endsAt'), ''); await ui.save();
}
async function run() {
    get('tests').disabled = true; const originalConfirm = window.confirm; window.confirm = () => true;
    const results = []; const report = message => { results.push(message); get('result').textContent = results.join('\n'); };
    try {
        record = approved = null; fail = null; ui.reset(); await ui.load('#popups');
        check(!ui.get('empty').hidden && !ui.get('new').hidden, 'Empty state with create action');
        await seed(); check(record.elements.heading === 'Ein Hinweis für unsere Besucher' && !record.elements.image, 'Configured content saved');
        report('✓ AJAX-Anlegen, konfigurierte Eingaben und Entwurfsspeicherung');
        fill(ui.get('startsAt'), '2090-01-01T00:00'); await ui.save(); await ui.transition('publish');
        check(ui.get('publication').textContent.includes('Geplant'), 'Scheduled state');
        await website.load(); check(!website.get('empty').hidden && !website.dialog.open, 'Future campaigns stay hidden');
        report('✓ Geplante Veröffentlichung ist im CMS sichtbar, auf der Website noch nicht');
        fill(ui.get('startsAt'), ''); await ui.save(); await ui.transition('publish'); await website.load(); await wait(() => website.dialog.open);
        check(website.get('content').textContent.includes('Ein Hinweis für unsere Besucher'), 'Public content');
        check(website.dialog.scrollWidth <= website.dialog.clientWidth, 'Popup must not scroll horizontally');
        check(website.get('close').getBoundingClientRect().height <= parseFloat(getComputedStyle(website.get('close')).fontSize) * 4, 'Close label must not wrap into a vertical column');
        website.get('close').click(); check(!website.dialog.open, 'Native close action');
        report('✓ Aktive Website-Ausgabe mit nativem Dialog und Schließen');
        content('Privater neuer Entwurf'); await ui.save(); await website.load(); await wait(() => website.dialog.open);
        check(!website.get('content').textContent.includes('Privater neuer Entwurf'), 'Draft must not leak'); website.close();
        await ui.transition('unpublish'); await website.load(); check(!website.get('empty').hidden, 'Withdrawal');
        report('✓ Entwurf bleibt privat, Zurückziehen stoppt weitere Auslieferung');
        fill(ui.get('name'), 'Nicht verlieren'); fail = new Error('Test-Verbindungsfehler'); await ui.save();
        check(ui.get('name').value === 'Nicht verlieren' && !ui.get('retry').hidden, 'Retry preserves draft');
        fail = null; await ui.retry(); check(!ui.get('success').hidden, 'Retry succeeded');
        fail = Object.assign(new Error('Test-Versionskonflikt'), { status: 409 }); await ui.save(); check(!ui.get('reload').hidden, 'Deliberate conflict reload'); fail = null;
        report('✓ Fehler/Wiederholen und Versionskonflikt erhalten Eingaben');
        ui.dirty = false; context.canEdit = false; await ui.load('#popups/' + record.id); const before = writes; await ui.save();
        check(ui.get('settings').disabled && writes === before, 'Readonly access'); context.canEdit = true; await ui.load('#popups/' + record.id);
        const targets = [...get('campaigns').querySelectorAll('button, input, select, a')].filter(node => node.getClientRects().length);
        check(targets.every(node => node.getBoundingClientRect().height >= 48 && node.getBoundingClientRect().width >= 48), 'Touch target size');
        check(document.documentElement.scrollWidth <= innerWidth, 'Horizontal overflow');
        report('✓ Nur-Lesen, 48-Pixel-Bedienziele und Layout ohne Seitenüberlauf');
        report('PASS: Alle Popup-Browserprüfungen bestanden. Keine echten Daten gespeichert.');
    } catch (error) { get('result').textContent += '\nFAIL: ' + error.stack; }
    finally { window.confirm = originalConfirm; get('tests').disabled = false; website.close(); }
}
get('tests').addEventListener('click', run);
get('large').addEventListener('click', () => document.documentElement.classList.toggle('large-text'));
get('manual').addEventListener('click', async () => { ui.dirty = false; await seed(); });
get('website').addEventListener('click', async () => { ui.dirty = false; await seed(); approved = clone(record); await website.load(); });
await ui.load('#popups');
