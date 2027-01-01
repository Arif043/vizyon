import { AuthApi } from '../auth/api.js';
import { areaFromHash as requestedArea, renderArea, applyAccess, editorAreas, navArea, currentHash } from './areas.js';
import { installRouting } from './page-routing.js';
import { BlogsOverview } from './blogs.js';
import { installPageNavigation } from '../page-navigation.js';
import { UserManagement } from './users.js'; import { initials } from './user-row.js';
import { UserCreation } from './user-creation.js';
import { ApiTokens } from './api-tokens.js';
import { GeneralSettings } from './general.js';
import { SeoSettings } from './seo.js';
import { SocialProfiles } from './social-profiles.js';
import { Presentation } from './presentation.js';
import { ContentLanguage } from './content-language.js';
import { ContentBrowser } from './content.js';
import { Statistics } from './statistics.js';
import { AppointmentStatistics } from './appointment-statistics.js';
import { GeneralContent } from './general-content.js';
import { Campaigns } from './campaigns.js';
import { Appointments } from './appointments.js'; import { Downloads } from './downloads.js';
import { MobileNavigation } from './mobile-navigation.js';
import { snackbar } from './snackbar.js';
import { RobotsSettings } from './robots.js';
import { LlmsSettings } from './llms.js';
import { MailTextsSettings } from './mail-texts.js';
import { PasswordChange } from './password-change.js'; import { SettingsPager, guardPageLink } from './settings-pager.js';
import { Emails } from './emails.js';
/** Reveals protected overview data only after authentication. */
export function startDashboard(root) {
    snackbar.mount(root.querySelector('#cms-snackbar'));
    new MobileNavigation(root);
    const areaFromHash = hash => root.dataset.adminAccess === 'false' && !editorAreas.includes(requestedArea(hash)) ? 'content' : requestedArea(hash);
    const api = new AuthApi(root.dataset.basePath, guest);
    const get = id => root.querySelector(`#${id}`);
    const controller = new AbortController();
    const users = new UserManagement(get('user-management'), api, load);
    const userCreation = new UserCreation(root, api, load);
    const apiTokens = new ApiTokens(root, api);
    const passwords = new PasswordChange(root, api, load);
    const robots = new RobotsSettings(get('robots-settings'), api);
    const llms = new LlmsSettings(get('llms-settings'), api);
    const mailTexts = new MailTextsSettings(get('mail-texts-settings'), api);
    const general = new GeneralSettings(get('general-settings'), api);
    const seo = new SeoSettings(get('general-settings'), api);
    const social = new SocialProfiles(get('social-settings'), api, get('social-row-template'));
    const contentLanguage = new ContentLanguage(get('content-language'), api);
    const customGeneral = new GeneralContent(get('general-content'), api, locale => contentLanguage.select(locale));
    const content = new ContentBrowser(get('content-browser'), api, locale => contentLanguage.select(locale));
    const presentation = new Presentation(get('presentation-settings'), api, policy => contentLanguage.render(policy));
    const statistics = new Statistics(get('statistics-panel'), api, new AppointmentStatistics(get('appointment-statistics'), api, () => root.dataset.appointments === 'true'));
    const blogs = new BlogsOverview(get('blogs-overview'), api);
    const campaigns = new Campaigns(get('campaigns'), api, locale => contentLanguage.select(locale));
    const appointments = new Appointments(get('appointments'), api); const downloads = new Downloads(get('downloads'), api);
    const emails = new Emails(get('emails'), api, () => { downloads.cache = null; });
    guardPageLink(get('mail-texts-open'));
    // The system texts moved from "Allgemein" to "E-Mails"; old links keep working.
    const moved = () => { if (location.hash === '#general/mail-texts') history.replaceState(null, '', '#emails/system'); };
    moved();
    const pager = new SettingsPager(get('general-settings')), loadGeneral = () => { customGeneral.load(); pager.sync(location.hash); };
    let busy = false, leaving = false, retry = load;
    const states = ['dashboard-loading', 'dashboard-error', 'dashboard-guest', 'dashboard-content'];
    function state(active) { states.forEach(id => { get(id).hidden = id !== active; }); }
    function guest() {
        if (leaving) return;
        leaving = true;
        snackbar.enable(false);
        applyAccess(root, null);
        userCreation.setAccess(false);
        apiTokens.setAccess(false);
        passwords.setUser(null);
        robots.setAccess(false);
        robots.close();
        llms.setAccess(false);
        llms.close();
        mailTexts.setAccess(false);
        mailTexts.close();
        state(null);
        contentLanguage.reset();
        content.reset();
        customGeneral.reset();
        statistics.reset(); blogs.clear();
        campaigns.reset(); appointments.reset(); downloads.reset(); emails.reset();
        get('user-management').hidden = true;
        general.setAccess(false);
        general.close(true);
        seo.setAccess(false);
        social.setAccess(false);
        presentation.setAccess(false);
        seo.close();
        get('logout').hidden = true;
        get('account-username').textContent = ''; get('account-initials').textContent = get('account-group').textContent = '';
        root.dispatchEvent(new Event('pageleave'));
        window.location.replace(`${api.basePath}/admin/login`);
    }
    function error(failure) {
        if (failure.status === 401) return guest();
        get('dashboard-error-message').textContent = failure.message;
        get('dashboard-error').hidden = false;
        get('dashboard-loading').hidden = true;
        get('dashboard-retry').focus();
    }
    async function run(operation, retryAction) {
        if (busy) return;
        busy = true;
        retry = retryAction;
        get('dashboard-error').hidden = true;
        get('dashboard-loading').hidden = false;
        root.setAttribute('aria-busy', 'true');
        get('logout').disabled = true;
        try { await operation(); } catch (failure) { error(failure); }
        finally {
            busy = false;
            get('dashboard-loading').hidden = true;
            root.setAttribute('aria-busy', 'false');
            get('logout').disabled = false;
        }
    }
    function showAccount(data) {
        snackbar.enable(true);
        applyAccess(root, data.user, data.appointments);
        renderArea(root, areaFromHash(location.hash), false, navArea(location.hash, areaFromHash(location.hash)));
        get('account-username').textContent = data.user.fullName || data.user.username;
        get('account-initials').textContent = initials(data.user.fullName || data.user.username); get('account-group').textContent = data.user.groupLabel;
        get('user-username').textContent = data.user.username;
        get('account-role').textContent = data.user.groupLabel;
        get('user-count').hidden = data.userCount === null;
        get('user-count').textContent = `${data.userCount} Benutzer`;
        get('add-user').hidden = !data.user.admin;
        userCreation.setAccess(data.user.admin);
        apiTokens.setAccess(data.user.admin);
        passwords.setUser(data.user);
        robots.setAccess(data.user.admin);
        llms.setAccess(data.user.admin);
        mailTexts.setAccess(data.user.admin);
        get('user-management').hidden = !data.user.admin;
        get('logout').hidden = false;
        state('dashboard-content');
        general.setAccess(data.user.admin);
        seo.setAccess(data.user.admin);
        social.setAccess(data.user.admin);
        presentation.setAccess(data.user.admin);
        contentLanguage.load();
        if (areaFromHash(location.hash) === 'general') loadGeneral();
        if (areaFromHash(location.hash) === 'content') content.load(location.hash);
        if (areaFromHash(location.hash) === 'statistics') statistics.load();
        if (areaFromHash(location.hash) === 'blogs') blogs.load();
        if (areaFromHash(location.hash) === 'popups') campaigns.load(location.hash);
        if (areaFromHash(location.hash) === 'funnels') downloads.load(currentHash(location.hash));
        if (root.dataset.area === 'appointments') appointments.load(location.hash);
        if (areaFromHash(location.hash) === 'emails') emails.load(location.hash);
        if (data.user.admin && areaFromHash(location.hash) === 'users') users.load();
    }
    async function load() {
        await run(async () => {
            const session = await api.session();
            if (!session.user && session.registration?.setupAvailable) {
                return window.location.replace(`${api.basePath}/admin/register`);
            }
            if (!session.user) return guest();
            if (session.user.admin && session.onboardingRequired) return window.location.replace(`${api.basePath}/admin/register`);
            showAccount(await api.request('/api/v1/dashboard'));
        }, load);
    }
    async function logout() {
        if (!await customGeneral.allowLeave() || !await content.allowLeave() || !await campaigns.allowLeave() || !await appointments.allowLeave() || !await downloads.allowLeave() || !await emails.allowLeave()) return;
        await run(async () => {
            await api.request('/api/v1/auth/logout', {});
            guest();
        }, logout);
    }
    installRouting({ root, get, signal: controller.signal, areaFromHash, loadGeneral, moved, users, blogs, campaigns, appointments, downloads, emails, content, customGeneral, statistics });
    window.addEventListener('beforeunload', event => { if (!leaving && (content.dirty || content.saving || content.visual?.dirty || content.visual?.saving || customGeneral.dirty || customGeneral.saving || campaigns.dirty || campaigns.saving || appointments.dirty || appointments.saving || downloads.dirty || downloads.saving || emails.dirty || emails.busy)) { event.preventDefault(); event.returnValue = ''; } }, { signal: controller.signal });
    root.addEventListener('pageleave', () => { leaving = true; api.onSessionExpired = null; general.close(true); snackbar.destroy(); controller.abort(); passwords.setUser(null); userCreation.setAccess(false); apiTokens.setAccess(false); customGeneral.reset(); campaigns.reset(); appointments.reset(); downloads.reset(); emails.reset(); }, { once: true });
    get('dashboard-retry').addEventListener('click', () => retry());
    get('logout').addEventListener('click', logout);
    renderArea(root, areaFromHash(location.hash), false, navArea(location.hash, areaFromHash(location.hash)));
    installPageNavigation();
    load();
}
