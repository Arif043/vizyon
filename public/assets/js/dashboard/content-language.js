/** Keeps website editing context separate from the administration language. */
export class ContentLanguage {
    constructor(root, api) {
        this.root = root;
        this.api = api;
        this.loaded = false;
        this.busy = false;
        this.generation = 0;
        this.get('retry').addEventListener('click', () => this.load());
        this.get('select').addEventListener('change', () => this.select(this.get('select').value));
    }

    get(name) { return this.root.querySelector(`#content-language-${name}`); }

    async load() {
        if (this.busy || this.loaded) return;
        const generation = ++this.generation;
        this.busy = true;
        this.get('loading').hidden = false;
        this.get('error').hidden = true;
        this.root.setAttribute('aria-busy', 'true');
        try { const data = await this.api.request('/api/v1/general'); if (generation === this.generation) this.render(data.routing); }
        catch (error) { if (generation === this.generation) this.error(error); }
        finally { if (generation === this.generation) this.finish(); }
    }

    error(error) {
        this.get('error-message').textContent = error.message;
        this.get('error').hidden = false;
    }

    finish() {
        this.busy = false;
        this.get('loading').hidden = true;
        this.root.setAttribute('aria-busy', 'false');
    }

    render(policy) {
        ++this.generation;
        this.finish();
        this.loaded = true;
        this.get('error').hidden = true;
        this.languages = policy.languages;
        this.options(policy.languages);
        this.get('control').hidden = policy.languages.length <= 1;
        this.get('empty').hidden = policy.languages.length !== 0;
        const remembered = this.api.contentLocale || this.remembered();
        this.select(policy.languages.some(item => item.locale === remembered) ? remembered : policy.defaultLocale);
    }

    options(languages) {
        const select = this.get('select');
        select.replaceChildren();
        for (const language of languages) {
            const option = document.createElement('option');
            option.value = language.locale;
            option.textContent = language.label;
            select.append(option);
        }
    }

    remembered() {
        try { return sessionStorage.getItem('vizyon-content-locale'); } catch { return null; }
    }

    select(locale) {
        if (locale && !this.languages.some(item => item.locale === locale)) return;
        this.api.contentLocale = locale || null;
        this.get('select').value = locale || '';
        this.root.closest('[data-dashboard]').dataset.contentLocale = locale || '';
        try { if (locale) sessionStorage.setItem('vizyon-content-locale', locale); else sessionStorage.removeItem('vizyon-content-locale'); } catch {}
        this.get('status').textContent = locale ? `Inhaltssprache: ${this.languages.find(item => item.locale === locale)?.label}.` : '';
        this.root.dispatchEvent(new CustomEvent('contentlanguagechange', { bubbles: true, detail: { locale: locale || null } }));
    }

    reset() {
        ++this.generation;
        this.loaded = false;
        this.finish();
        this.get('control').hidden = this.get('error').hidden = this.get('empty').hidden = true;
        this.api.contentLocale = null;
        this.get('status').textContent = '';
        this.root.closest('[data-dashboard]').dataset.contentLocale = '';
    }
}
