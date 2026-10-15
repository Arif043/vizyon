const clamp = (value, low, high) => Math.max(low, Math.min(high, Math.round(value)));
export function boundRect(rect, width, height) {
    const w = clamp(rect.width, 1, width); const h = clamp(rect.height, 1, height);
    return { x: clamp(rect.x, 0, width - w), y: clamp(rect.y, 0, height - h), width: w, height: h };
}
export function centerRect(width, height, ratio = 0) {
    let w = width * 0.8; let h = height * 0.8;
    if (ratio) { w = Math.min(w, h * ratio); h = w / ratio; }
    return boundRect({ x: (width - w) / 2, y: (height - h) / 2, width: w, height: h }, width, height);
}
export function dragRect(start, end, width, height, ratio = 0) {
    let w = Math.max(1, Math.abs(end.x - start.x)); let h = Math.max(1, Math.abs(end.y - start.y));
    if (ratio) {
        w = Math.max(w, h * ratio); h = w / ratio;
        const availableWidth = end.x < start.x ? start.x : width - start.x;
        const availableHeight = end.y < start.y ? start.y : height - start.y;
        const scale = Math.min(1, availableWidth / w, availableHeight / h); w *= scale; h *= scale;
    }
    return boundRect({ x: end.x < start.x ? start.x - w : start.x, y: end.y < start.y ? start.y - h : start.y, width: w, height: h }, width, height);
}
export function keyboardRect(rect, dx, dy, width, height, resize = false, ratio = 0) {
    if (!resize) return boundRect({ ...rect, x: rect.x + dx, y: rect.y + dy }, width, height);
    let w = Math.max(1, rect.width + dx); let h = Math.max(1, rect.height + dy);
    if (ratio) { if (dx) h = w / ratio; else w = h * ratio; }
    const scale = Math.min(1, width / w, height / h);
    return boundRect({ ...rect, width: w * scale, height: h * scale }, width, height);
}
