/** Original recipes inspired by familiar photo looks, not Instagram's proprietary filters. */
const recipes = Object.freeze({
    clarendon: { contrast: 0.18, brightness: 1.03, color: [['saturate', 18], ['blue', 10], ['red', -3]] },
    gingham: { contrast: -0.18, brightness: 1.06, color: [['desaturate', 18], ['blue', 6], ['red', 3]] },
    juno: { contrast: 0.12, brightness: 1.02, color: [['saturate', 22], ['red', 12], ['green', 5], ['blue', -8]] },
    lark: { contrast: -0.06, brightness: 1.12, color: [['desaturate', 10], ['green', 6], ['blue', 8]] },
    ludwig: { contrast: 0.1, brightness: 1.04, color: [['desaturate', 24], ['red', 14], ['green', 2], ['blue', -6]] },
    valencia: { contrast: -0.12, brightness: 1.08, color: [['desaturate', 8], ['red', 15], ['green', 7], ['blue', -12]] }
});

/** Applies a bounded Jimp recipe to the caller's clone; strength blending stays shared. */
export function socialLook(image, key) {
    if (!Object.hasOwn(recipes, key)) return;
    const recipe = recipes[key];
    image.contrast(recipe.contrast).brightness(recipe.brightness);
    image.color(recipe.color.map(([apply, value]) => ({ apply, params: [value] })));
}
