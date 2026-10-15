let pending;

/** Loads the pinned same-origin library only when a blog post is opened. */
export function loadQuill(assetsPath) {
    if (globalThis.Quill) return Promise.resolve(globalThis.Quill);
    if (pending) return pending;
    pending = new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = `${assetsPath}/vendor/quill/quill.js`; script.async = true;
        const timer = setTimeout(() => fail(), 12000);
        function fail() {
            clearTimeout(timer); script.remove(); pending = null;
            reject(new Error('Der Texteditor konnte nicht geladen werden. Bitte erneut versuchen.'));
        }
        script.onload = () => {
            clearTimeout(timer);
            if (!globalThis.Quill) { fail(); return; }
            resolve(globalThis.Quill);
        };
        script.onerror = fail;
        document.head.append(script);
    });
    return pending;
}
