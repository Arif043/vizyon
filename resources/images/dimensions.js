export const MAX_PIXELS = 12000000;
export const MAX_EDGE = 8192;

/** Checks dimensions before allocating decoded RGBA buffers, including PNG, JPEG and WebP. */
export function dimensions(buffer) {
    const bytes = new Uint8Array(buffer); const data = new DataView(buffer);
    const text = (start, length) => String.fromCharCode(...bytes.subarray(start, start + length));
    let width; let height;
    if (bytes.length >= 24 && bytes[0] === 137 && text(1, 3) === 'PNG') {
        width = data.getUint32(16); height = data.getUint32(20);
    } else if (bytes[0] === 255 && bytes[1] === 216) {
        let offset = 2;
        while (offset + 4 <= bytes.length) {
            if (bytes[offset++] !== 255) break;
            while (bytes[offset] === 255) offset++;
            const marker = bytes[offset++];
            if (marker === 217 || marker === 218) break;
            if (marker === 1 || (marker >= 208 && marker <= 215)) continue;
            if (offset + 2 > bytes.length) break;
            const length = data.getUint16(offset);
            if (length < 2 || offset + length > bytes.length) break;
            if ([192, 193, 194, 195, 197, 198, 199, 201, 202, 203, 205, 206, 207].includes(marker) && length >= 7) {
                height = data.getUint16(offset + 3); width = data.getUint16(offset + 5); break;
            }
            offset += length;
        }
    } else if (bytes.length >= 30 && text(0, 4) === 'RIFF' && text(8, 4) === 'WEBP') {
        for (let offset = 12; offset + 8 <= bytes.length;) {
            const kind = text(offset, 4); const length = data.getUint32(offset + 4, true); const start = offset + 8;
            if (start + length > bytes.length) break;
            if (kind === 'VP8X' && length >= 10) {
                width = 1 + bytes[start + 4] + (bytes[start + 5] << 8) + (bytes[start + 6] << 16);
                height = 1 + bytes[start + 7] + (bytes[start + 8] << 8) + (bytes[start + 9] << 16); break;
            }
            if (kind === 'VP8L' && length >= 5 && bytes[start] === 47) {
                const bits = data.getUint32(start + 1, true); width = 1 + (bits & 16383); height = 1 + ((bits >>> 14) & 16383); break;
            }
            if (kind === 'VP8 ' && length >= 10) { width = data.getUint16(start + 6, true) & 16383; height = data.getUint16(start + 8, true) & 16383; break; }
            offset = start + length + (length % 2);
        }
    }
    limits(width, height); return { width, height };
}
export function limits(width, height) {
    if (!Number.isInteger(width) || !Number.isInteger(height) || width < 1 || height < 1) throw new Error('Das Bildformat oder die Bildabmessungen konnten nicht gelesen werden.');
    if (width > MAX_EDGE || height > MAX_EDGE || width * height > MAX_PIXELS) throw new Error('Für die Bildbearbeitung sind maximal 12 Megapixel und 8192 Pixel je Seite erlaubt.');
}
