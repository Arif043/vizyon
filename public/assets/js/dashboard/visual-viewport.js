const MIN = 320;
const STEP = 10;
const KEY = 'vizyon.visual.width';

/** Clamps a frame width to the allowed range; `available` is the stage width. */
export function clampWidth(width, available) {
    const max = Math.max(MIN, Math.floor(available));
    return Math.min(max, Math.max(MIN, Math.round(Number(width) || 390)));
}

/**
 * Desktop/Mobil toggle and the width of the mobile frame: presets in a select, plus a drag handle
 * (also arrow keys, Home, End) at the frame's edge. The width survives reloads in this browser.
 */
export class VisualViewport {
    constructor(dialog) {
        this.dialog = dialog; this.stage = this.get('stage'); this.select = this.get('width'); this.handle = this.get('resize');
        for (const radio of dialog.querySelectorAll('input[name="visual-device"]')) radio.addEventListener('change', () => this.device(radio.value));
        this.select.addEventListener('change', () => { if (this.select.value) this.apply(this.select.value); });
        this.handle.addEventListener('pointerdown', event => this.drag(event));
        this.handle.addEventListener('keydown', event => this.key(event));
        this.apply(this.stored());
    }
    get(id) { return this.dialog.querySelector(`#visual-${id}`); }
    stored() { try { return globalThis.localStorage?.getItem(KEY) || 390; } catch { return 390; } }
    device(value) {
        this.stage.dataset.device = value;
        this.get('width-field').hidden = value !== 'mobile';
        if (value === 'mobile') this.apply(this.width);
    }
    /** Stage width minus room for the handle on both sides (the frame is centred). */
    available() { return (this.stage.clientWidth || 1664) - 64; }
    apply(width) {
        this.width = clampWidth(width, this.available());
        this.stage.style.setProperty('--visual-width', `${this.width}px`);
        this.handle.setAttribute('aria-valuenow', String(this.width));
        this.handle.setAttribute('aria-valuemax', String(clampWidth(Infinity, this.available())));
        this.handle.setAttribute('aria-valuetext', `${this.width} Pixel`);
        this.select.value = [...this.select.options].some(option => option.value === String(this.width)) ? String(this.width) : '';
        this.get('width-value').textContent = `${this.width} px`;
        try { globalThis.localStorage?.setItem(KEY, String(this.width)); } catch { /* Storage is a convenience only. */ }
    }
    /** The frame is centred, so moving the right edge by d changes the width by 2d. */
    drag(event) {
        event.preventDefault(); this.handle.focus();
        const start = event.clientX, width = this.width;
        this.stage.dataset.resizing = '';
        const move = moved => this.apply(width + 2 * (moved.clientX - start));
        const end = () => { delete this.stage.dataset.resizing; removeEventListener('pointermove', move); removeEventListener('pointerup', end); };
        addEventListener('pointermove', move); addEventListener('pointerup', end);
    }
    key(event) {
        const change = { ArrowLeft: -STEP, ArrowDown: -STEP, ArrowRight: STEP, ArrowUp: STEP }[event.key];
        if (change) this.apply(this.width + change);
        else if (event.key === 'Home') this.apply(MIN);
        else if (event.key === 'End') this.apply(Infinity);
        else return;
        event.preventDefault();
    }
}
