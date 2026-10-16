/** Compact disclosure navigation reusing the same authorized links and AJAX routes. */
export class MobileNavigation {
    constructor(root) {
        this.root = root; this.controller = new AbortController();
        this.toggle = root.querySelector('#mobile-nav-toggle'); this.nav = root.querySelector('#cms-navigation');
        this.media = window.matchMedia('(min-width: 64rem)');
        const options = { signal: this.controller.signal };
        root.dataset.mobileNavigation = 'true'; this.toggle.hidden = false; this.close();
        this.toggle.addEventListener('click', () => this.opened() ? this.close() : this.open(), options);
        this.nav.addEventListener('click', event => { if (event.target.closest('a[data-area]')) this.close(); }, options);
        root.addEventListener('keydown', event => {
            if (event.key === 'Escape' && this.opened()) { event.preventDefault(); this.close(true); }
        }, options);
        document.addEventListener('click', event => {
            if (!this.toggle.contains(event.target) && !this.nav.contains(event.target)) this.close();
        }, options);
        document.addEventListener('focusin', event => {
            if (!this.toggle.contains(event.target) && !this.nav.contains(event.target)) this.close();
        }, options);
        this.media.addEventListener('change', () => {
            const focused = document.activeElement;
            this.close();
            if (this.media.matches && focused === this.toggle) this.links()[0]?.focus();
            if (!this.media.matches && this.nav.contains(focused)) this.toggle.focus();
        }, options);
        root.addEventListener('pageleave', () => this.controller.abort(), { once: true });
    }
    opened() { return this.root.dataset.mobileNavOpen === 'true'; }
    links() { return [...this.nav.querySelectorAll('a[data-area]')].filter(link => !link.hidden); }
    open() {
        if (this.media.matches || !this.links().length) return;
        this.root.dataset.mobileNavOpen = 'true'; this.toggle.setAttribute('aria-expanded', 'true');
    }
    close(focus = false) {
        this.root.dataset.mobileNavOpen = 'false'; this.toggle.setAttribute('aria-expanded', 'false');
        if (focus && !this.media.matches) this.toggle.focus();
    }
}
