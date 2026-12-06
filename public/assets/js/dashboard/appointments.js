import { elementNode } from './element-core.js';
import { dialogs } from './action-dialog.js';
import { snackbar } from './snackbar.js';
import { HoursEditor } from './appointment-hours.js';
import { TypeEditor } from './appointment-types.js';
import { StaffEditor } from './appointment-staff.js';
import { BookingEditor } from './appointment-bookings.js';
import { SettingsEditor } from './appointment-settings.js';

const tabs = ['bookings', 'hours', 'types', 'staff', 'settings'];
const titles = { bookings: 'booking', types: 'type', staff: 'staff' };

/** Parses #appointments (bookings), #appointments/bookings/id, #appointments/hours|settings and #appointments/types|staff[/new|/id]. */
export function appointmentRoute(hash) {
    if (hash === '#appointments/hours' || hash === '#appointments/settings') return { tab: hash.slice(14), id: '' };
    const booking = /^#appointments\/bookings\/([1-9][0-9]{0,8})$/.exec(hash);
    if (booking) return { tab: 'bookings', id: Number(booking[1]) };
    const match = /^#appointments\/(types|staff)(?:\/(new|[1-9][0-9]{0,8}))?$/.exec(hash);
    if (!match) return { tab: 'bookings', id: '' };
    return { tab: match[1], id: match[2] === 'new' ? 'new' : match[2] ? Number(match[2]) : '' };
}

/** The appointment area: one shared state, five tabs, versioned AJAX writes and four visible states. */
export class Appointments {
    constructor(root, api) {
        this.root = root; this.api = api; this.generation = 0; this.saving = false; this.data = null; this.hash = '#appointments';
        this.get = key => root.querySelector(`#appointment-${key}`);
        this.editors = { bookings: new BookingEditor(this), hours: new HoursEditor(this), types: new TypeEditor(this), staff: new StaffEditor(this), settings: new SettingsEditor(this) };
        this.get('retry').addEventListener('click', () => this.retry?.());
        this.get('reload').addEventListener('click', async () => { if (await this.allowLeave()) this.load(this.hash); });
        root.addEventListener('click', event => this.navigate(event));
    }
    get dirty() { return Object.values(this.editors).some(editor => editor.dirty); }
    async allowLeave() {
        if (this.saving || (this.dirty && !await dialogs.confirm('Ungespeicherte Änderungen an den Terminen verwerfen?')) || this.saving) return false;
        for (const editor of Object.values(this.editors)) editor.dirty = false;
        return true;
    }
    async navigate(event) {
        const link = event.target.closest?.('a[data-appointment-link]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault(); if (!await this.allowLeave()) return;
        history.pushState(null, '', link.getAttribute('href'));
        if (this.data) this.show(location.hash, true); else this.load(location.hash);
    }
    async load(hash = location.hash) {
        if (this.saving || (this.dirty && !await this.allowLeave())) { history.replaceState(null, '', this.hash); return; }
        const generation = ++this.generation; this.retry = () => this.load(this.hash);
        this.hash = hash.startsWith('#appointments') ? hash : '#appointments'; this.begin('Termine werden geladen …');
        try {
            const data = await this.api.request('/api/v1/admin/appointments');
            if (generation !== this.generation) return;
            this.data = data; this.finish(); await this.show(this.hash);
        } catch (error) {
            if (generation === this.generation) { this.finish(); this.hidePanels(); this.error(error); }
        }
    }
    /** Renders the tab of a route from the loaded state; only the bookings tab requests its own list. */
    show(hash, focus = false) {
        const route = appointmentRoute(hash); this.hash = hash;
        for (const tab of tabs) {
            this.get(tab).hidden = tab !== route.tab;
            if (tab === route.tab) this.get(`tab-${tab}`).setAttribute('aria-current', 'page'); else this.get(`tab-${tab}`).removeAttribute('aria-current');
        }
        if (route.tab === 'types' && this.data.defaultLocale === null) this.notice('Bitte zuerst unter „Allgemein“ eine Website-Sprache festlegen. Terminarten brauchen einen Namen in dieser Sprache.');
        const rendered = this.editors[route.tab].render(this.data, route.id);
        if (focus && route.id) this.get(`${titles[route.tab]}-title`).focus();
        return rendered;
    }
    hidePanels() { for (const tab of tabs) this.get(tab).hidden = true; }
    /** Sends one write; the answer is the complete fresh state. Options: retry, done, fields, describe, next. */
    async write(path, payload, message, options = {}) {
        if (this.saving) return;
        const generation = this.generation; this.saving = true; this.retry = options.retry; this.begin('Wird gespeichert …', true);
        try {
            const data = await this.api.request(`/api/v1/admin/appointments${path}`, payload, {}, 30000);
            if (generation !== this.generation) return;
            options.done?.(); options.fields?.({}); this.data = data;
            const next = options.next?.(data) ?? this.hash; history.replaceState(null, '', next);
            this.finish(); this.show(next);
            this.get('success').textContent = message; this.get('success').hidden = false; snackbar.show(message, this.get('success'));
        } catch (error) {
            if (error.code === 'invalid_csrf_token') await this.api.session().catch(() => {});
            if (generation === this.generation) { this.finish(); options.fields?.(error.fields || {}); this.error(error, options.describe); }
        } finally { this.saving = false; }
    }
    begin(text, saving = false) {
        this.get('loading').textContent = text; this.get('loading').hidden = false;
        this.get('error').hidden = this.get('success').hidden = true; this.get('error-fields').replaceChildren();
        this.root.setAttribute('aria-busy', 'true');
        for (const editor of Object.values(this.editors)) editor.busy(true);
        if (!saving) this.hidePanels();
    }
    finish() {
        this.get('loading').hidden = true; this.root.setAttribute('aria-busy', 'false');
        for (const editor of Object.values(this.editors)) editor.busy(false);
    }
    notice(text) { this.get('success').textContent = text; this.get('success').hidden = false; }
    error(error, describe = () => '') {
        this.get('error-message').textContent = error.message;
        const items = Object.entries(error.fields || {}).map(([key, text]) => { const label = describe(key); return elementNode('li', label ? `${label}: ${text}` : text); });
        this.get('error-fields').replaceChildren(...items);
        this.get('error').hidden = false; this.get('retry').hidden = [403, 404, 409, 422].includes(error.status);
        this.get('reload').hidden = error.status !== 409; this.get('error').focus();
    }
    suspend() { ++this.generation; }
    reset() { ++this.generation; this.data = null; this.saving = false; for (const editor of Object.values(this.editors)) editor.dirty = false; this.hidePanels(); this.finish(); }
}
