/** Full screen for the funnel diagram: the working area covers the window and the browser hides its own frame where it allows that. */
export class FunnelFullscreen {
    #work; #button; #canvas; #document;

    /** Bind the working area, its toggle label and the diagram. */
    constructor(work, button, canvas, page = globalThis.document) {
        this.#work = work;
        this.#button = button;
        this.#canvas = canvas;
        this.#document = page;
        button.addEventListener('click', () => this.toggle());
        work.addEventListener('keydown', event => this.#key(event));
        page?.addEventListener?.('fullscreenchange', () => { if (!page.fullscreenElement && this.active) this.toggle(false); });
    }

    /** Whether the diagram fills the window. */
    get active() {
        return this.#work.hasAttribute('data-fullscreen');
    }

    /** Switch the mode, or set it; the label names what the next press does. */
    toggle(on = !this.active) {
        this.#work.toggleAttribute('data-fullscreen', on);
        this.#button.setAttribute('aria-pressed', String(on));
        this.#button.textContent = on ? 'Vollbild verlassen' : 'Vollbild';
        this.#native(on);
        // The frame changes completely, so the diagram shows all its steps again.
        this.#canvas.dispatchEvent?.(new Event('funnel:fit'));
    }

    #native(on) {
        const page = this.#document; const root = page?.documentElement;
        // The window mode works on its own; a browser that refuses the real full screen just keeps its frame.
        if (on && !page?.fullscreenElement) root?.requestFullscreen?.()?.catch?.(() => {});
        if (!on && page?.fullscreenElement) page.exitFullscreen?.()?.catch?.(() => {});
    }

    #key(event) {
        // Escape first ends a pending connection or closes a select; only a plain Escape leaves the mode.
        if (event.key !== 'Escape' || !this.active || this.#canvas.hasAttribute('data-connecting') || event.target.tagName === 'SELECT') return;
        this.toggle(false);
        this.#button.focus();
    }
}
