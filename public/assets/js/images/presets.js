/** Shared names and defaults; pixels are always processed by the local Jimp worker. */
export const presets = Object.freeze({
    none: 'Original', clarendon: 'Clarendon', gingham: 'Gingham', juno: 'Juno', lark: 'Lark', ludwig: 'Ludwig', valencia: 'Valencia',
    mono: 'Schwarzweiß', noir: 'Noir', sepia: 'Sepia', warm: 'Warm', cool: 'Kühl', vivid: 'Kräftig',
    vintage: 'Vintage', soft: 'Soft', matte: 'Matt', cinema: 'Kino', invert: 'Negativ'
});
export const adjustments = Object.freeze({
    brightness: { label: 'Helligkeit', min: -50, max: 50 }, contrast: { label: 'Kontrast', min: -50, max: 50 },
    saturation: { label: 'Sättigung', min: -100, max: 100 }, warmth: { label: 'Wärme', min: -100, max: 100 },
    hue: { label: 'Farbton', min: -180, max: 180 }, sharpness: { label: 'Schärfe', min: 0, max: 100 },
    blur: { label: 'Weichzeichnen', min: 0, max: 100 }, vignette: { label: 'Vignette', min: 0, max: 100 }
});
export const defaultLook = () => ({ preset: 'none', intensity: 100, ...Object.fromEntries(Object.keys(adjustments).map(key => [key, 0])) });
