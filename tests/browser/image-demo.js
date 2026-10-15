/** Deterministic landscape fixture; no personal photos or external image requests. */
export async function demoImage(width, height) {
    const canvas = document.createElement('canvas'); canvas.width = width; canvas.height = height;
    const context = canvas.getContext('2d'); const sky = context.createLinearGradient(0, 0, 0, height);
    sky.addColorStop(0, '#90b5bd'); sky.addColorStop(0.52, '#e5ddd0'); sky.addColorStop(1, '#718e7c'); context.fillStyle = sky; context.fillRect(0, 0, width, height);
    context.fillStyle = '#f5e6bb'; context.beginPath(); context.arc(width * 0.74, height * 0.24, width * 0.075, 0, Math.PI * 2); context.fill();
    const mountain = (color, points) => { context.fillStyle = color; context.beginPath(); context.moveTo(0, height); for (const [x, y] of points) context.lineTo(x * width, y * height); context.lineTo(width, height); context.fill(); };
    mountain('#8a9b92', [[0, .56], [.17, .35], [.28, .49], [.48, .28], [.68, .53], [.88, .42], [1, .53]]);
    mountain('#546f69', [[0, .74], [.16, .57], [.34, .7], [.61, .5], [.78, .66], [1, .56]]);
    mountain('#2a4f49', [[0, .82], [.15, .77], [.3, .87], [.5, .72], [.72, .85], [1, .72]]);
    for (let index = 0; index < 26; index++) {
        const x = width * (index / 25); const base = height * (.88 + Math.sin(index * 1.7) * .04); const size = height * (.13 + (index % 4) * .03);
        context.fillStyle = '#183b35'; context.beginPath(); context.moveTo(x, base - size); context.lineTo(x - size * .27, base); context.lineTo(x + size * .27, base); context.fill();
    }
    return new File([await new Promise(resolve => canvas.toBlob(resolve))], 'landschaft-test.png', { type: 'image/png' });
}
