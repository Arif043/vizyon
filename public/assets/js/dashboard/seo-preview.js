const tags = { description: ['name', 'description'], author: ['name', 'author'], robots: ['name', 'robots'],
    ogSiteName: ['property', 'og:site_name'],
    googleVerification: ['name', 'google-site-verification'] };
const escape = value => String(value).replace(/[&<>"']/g, character => ({ '&': '&amp;', '<': '&lt;',
    '>': '&gt;', '"': '&quot;', "'": '&#039;' })[character]);
const meta = (attribute, name, value) => `<meta ${attribute}="${name}" content="${escape(value)}">`;
const text = value => (value || '').trim().replace(/[\r\n\t]+/g, ' ');
const absolute = (path, origin) => path.startsWith('/') ? origin + path : path;
const jsonLd = value => '<script type="application/ld+json">\n' + JSON.stringify(value, null, 2)
    .replace(/[<>&']/g, character => ({ '<': '\\u003C', '>': '\\u003E', '&': '\\u0026', "'": '\\u0027' })[character]) + '\n</script>';

/** Illustrative homepage output: rendered via textContent, never executed in the dashboard. */
export function headPreview(values, context = {}) {
    const output = Object.entries(tags).filter(([key]) => text(values[key])).map(([key, [attribute, name]]) =>
        meta(attribute, name, text(values[key])));
    const origin = context.origin || 'https://example.invalid';
    const name = text(values.websiteName) || text(values.ogSiteName) || context.defaultTitle || '{Website-Name}';
    const pageTitle = context.defaultTitle || '{Seitentitel}';
    const title = values.titleTemplate ? text(values.titleTemplate).replaceAll('{Seitentitel}', () => pageTitle).replaceAll('{Website-Name}', () => name) : context.defaultTitle;
    if (title) output.unshift(`<title>${escape(title)}</title>`, meta('property', 'og:title', title), meta('name', 'twitter:title', title));
    if (text(values.description)) output.push(meta('property', 'og:description', text(values.description)), meta('name', 'twitter:description', text(values.description)));
    if (title || text(values.description) || context.seoMedia?.preview?.url) output.push(meta('name', 'twitter:card', context.seoMedia?.preview?.url ? 'summary_large_image' : 'summary'));
    if (context.locale) output.push(meta('property', 'og:locale', context.locale.replaceAll('-', '_')));
    output.push(...imageTags(values, context, origin));
    output.push(...structured(values, context, origin));
    return output.join('\n');
}

function imageTags(values, context, origin) {
    const image = context.seoMedia?.preview?.url;
    if (!image) return [];
    const url = absolute(image, origin);
    const output = [meta('property', 'og:image', url), meta('name', 'twitter:image', url)];
    if (text(values.previewAlt)) output.push(meta('property', 'og:image:alt', text(values.previewAlt)), meta('name', 'twitter:image:alt', text(values.previewAlt)));
    return output;
}

function structured(values, context, origin) {
    const output = [];
    if (text(values.websiteName)) {
        const site = { '@context': 'https://schema.org', '@type': 'WebSite', url: origin + '/', name: text(values.websiteName) };
        if (text(values.websiteAlternateName)) site.alternateName = text(values.websiteAlternateName);
        output.push(jsonLd(site));
    }
    if (text(values.publisherName)) {
        const organization = { '@context': 'https://schema.org', '@type': 'Organization', name: text(values.publisherName),
            url: origin + '/', sameAs: (context.socialProfiles || []).map(profile => profile.url) };
        if (context.seoMedia?.logo?.url) organization.logo = absolute(context.seoMedia.logo.url, origin);
        output.push(jsonLd(organization));
    }
    return output;
}

/** Explains dependencies instead of inventing meta tags for fields that are not meta tags. */
export function previewNotes(values, context) {
    const notes = ['Beispiel für die Startseite. Seitentitel und Seiten-SEO können diese Vorgaben überschreiben. Canonical und hreflang entstehen erst für eine konkrete veröffentlichte Seite.'];
    if (!context.origin) notes.push('https://example.invalid ist ein Platzhalter. Ohne WEBSITE_ORIGIN werden absolute URL-Tags und JSON-LD im Frontend nicht ausgegeben.');
    if (values.websiteAlternateName && !values.websiteName) notes.push('Der Kurzname benötigt zusätzlich einen Website-Namen für WebSite-JSON-LD.');
    if (values.previewAlt && !context.seoMedia?.preview?.url) notes.push('Der Bildalternativtext wird erst zusammen mit einem gespeicherten Vorschaubild ausgegeben.');
    if (context.seoMedia?.logo && !values.publisherName) notes.push('Das Logo benötigt einen Herausgebernamen für Organization-JSON-LD.');
    if (context.pendingMedia) notes.push('Neu ausgewählte Bilder erhalten erst nach erfolgreichem Speichern eine URL. Alte Bilder werden hier nicht als Ersatz für neue oder entfernte Bilder gezeigt.');
    return notes.join(' ');
}
