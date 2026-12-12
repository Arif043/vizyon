const pages = ['general', 'seo', 'social', 'presentation', 'robots', 'llms', 'mail-texts'];
const backIcon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m15 18-6-6 6-6"/></svg>';

/** Opens a settings dialog in place as a pushed page when it is marked as one, otherwise modally. */
export function present(dialog) {
    if (dialog.dataset?.page !== undefined && typeof dialog.show === 'function') dialog.show();
    else dialog.showModal();
}

/**
 * Lets a row link behave like a link for new tabs (modifier or middle click) and like an
 * in-app push otherwise; registered in the capture phase so it runs before the owner's handler.
 */
export function guardPageLink(link) {
    link?.addEventListener?.('click', event => {
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) event.stopImmediatePropagation();
        else event.preventDefault();
    }, { capture: true });
}

/** Adds the "‹ Parent" control to a page header and maps Escape to the page's close action. */
export function pageChrome(dialog, label, close) {
    if (!dialog?.querySelector) return null;
    const back = document.createElement('button');
    back.type = 'button';
    back.className = 'page-back';
    back.innerHTML = `${backIcon}<span></span>`;
    back.lastElementChild.textContent = label;
    back.addEventListener('click', close);
    dialog.querySelector('.seo-header')?.prepend(back);
    dialog.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || !dialog.open) return;
        event.preventDefault();
        close();
    });
    return back;
}

/**
 * Turns the Allgemein dialogs into an iOS-style navigation stack: a row pushes its page,
 * "Allgemein" pops it. Loading, drafts and saving stay with the owning settings modules.
 */
export class SettingsPager {
    constructor(root) {
        this.root = root;
        for (const key of pages) this.page(key);
    }

    get(key, part) { return this.root.querySelector(`#${key}-${part}`); }

    page(key) {
        const dialog = this.get(key, 'dialog');
        if (!dialog) return;
        dialog.dataset.page = key;
        guardPageLink(this.get(key, 'open'));
        pageChrome(dialog, 'Allgemein', () => this.get(key, 'close').click());
        dialog.addEventListener('close', () => this.popped(key), { capture: true });
        this.get(key, 'open').addEventListener('click', () => { if (dialog.open) this.pushed(key); });
    }

    pushed(key) {
        this.root.dataset.paged = key;
        this.root.closest?.('[data-dashboard]')?.setAttribute('data-paged', key);
        if (location.hash !== `#general/${key}`) history.pushState(null, '', `#general/${key}`);
        window.scrollTo?.({ top: 0 });
    }

    popped(key) {
        if (this.root.dataset.paged !== key) return;
        delete this.root.dataset.paged;
        this.root.closest?.('[data-dashboard]')?.removeAttribute('data-paged');
        if (location.hash === `#general/${key}`) history.replaceState(null, '', '#general');
        this.slideBack();
    }

    /** Lets the Allgemein list slide in from the left, mirroring the page that was pushed from the right. */
    slideBack() {
        if (!this.root.setAttribute) return;
        this.root.removeAttribute('data-push'); void this.root.offsetWidth; this.root.setAttribute('data-push', 'back');
    }

    /** Follows deep links and browser history: `#general/<page>` pushes, `#general` pops. */
    sync(hash = location.hash) {
        const wanted = /^#general\/([a-z-]+)$/.exec(hash)?.[1];
        for (const key of pages) {
            const dialog = this.get(key, 'dialog');
            if (dialog?.open && key !== wanted) this.get(key, 'close').click();
        }
        if (pages.includes(wanted) && !this.get(wanted, 'dialog')?.open) this.get(wanted, 'open')?.click();
    }
}
