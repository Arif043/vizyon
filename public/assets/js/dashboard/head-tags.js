/**
 * Website head output per CMS field, mirroring SeoHead::build(), SeoSettings::tags() and FaviconSet::links().
 * Patterns use {value} for the field's content; a function receives the raw value and returns patterns,
 * which lets one field write several tags (one per language, the favicon set). Text is escaped by renderTag().
 */
const meta = (attribute, name) => `<meta ${attribute}="${name}" content="{value}">`;
const title = ['<title>{value}</title>', meta('property', 'og:title'), meta('name', 'twitter:title')];
const imageAlt = [meta('property', 'og:image:alt'), meta('name', 'twitter:image:alt')];
const image = [meta('property', 'og:image'), meta('name', 'twitter:image'), '<meta name="twitter:card" content="summary_large_image">'];
const jsonLd = (type, property) => [`<script type="application/ld+json">{"@context":"https://schema.org","@type":"${type}","url":"…","${property}":"{value}"}</script>`];
const list = value => (Array.isArray(value) ? value : [value]).filter(Boolean);

/** The favicon set when the saved URL ends in "icon" (a generated set), else the single PNG link. */
function favicon(value) {
    const url = list(value)[0] || '';
    if (!/^https?:\/\/|^\//.test(url) || !url.endsWith('icon')) return ['<link rel="icon" type="image/png" sizes="32x32" href="{value}">'];
    const base = url.slice(0, -'icon'.length);
    return [`<link rel="icon" type="image/vnd.microsoft.icon" sizes="16x16 32x32 48x48" href="${base}ico">`, '<link rel="icon" type="image/png" sizes="32x32" href="{value}">',
        `<link rel="apple-touch-icon" sizes="180x180" href="${base}apple">`, `<link rel="manifest" href="${base}manifest">`];
}

export const headTags = {
    title, titleTemplate: title, defaultTitle: title,
    description: [meta('name', 'description'), meta('property', 'og:description'), meta('name', 'twitter:description')],
    author: [meta('name', 'author')],
    robots: [meta('name', 'robots')],
    ogSiteName: [meta('property', 'og:site_name')],
    googleVerification: [meta('name', 'google-site-verification')],
    previewAlt: imageAlt, imageAlt, preview: image, image,
    favicon,
    websiteName: jsonLd('WebSite', 'name'),
    websiteAlternateName: jsonLd('WebSite', 'alternateName'),
    publisherName: jsonLd('Organization', 'name'),
    logo: jsonLd('Organization', 'logo'),
    social: value => [`<script type="application/ld+json">{"@context":"https://schema.org","@type":"Organization","sameAs":[${list(value).map(url => `"${url.replaceAll('"', '\\"')}"`).join(',')}]}</script>`],
    languages: value => list(value).flatMap(locale => [`<link rel="alternate" hreflang="${locale}" href="…">`, `<meta property="og:locale" content="${locale.replace('-', '_')}">`]),
};

/** Conditions under which the tags appear, shown below them. */
export const headNotes = {
    favicon: 'Ab einem ausreichend großen Bild zusätzlich als ICO, Apple-Touch-Icon und Web-App-Manifest.',
    websiteName: 'Nur auf der Startseite, wenn WEBSITE_ORIGIN gesetzt ist.',
    websiteAlternateName: 'Nur zusammen mit dem Website-Namen, auf der Startseite und mit WEBSITE_ORIGIN.',
    publisherName: 'Nur auf der Startseite, wenn WEBSITE_ORIGIN gesetzt ist.',
    logo: 'Nur zusammen mit dem Herausgeber, auf der Startseite und mit WEBSITE_ORIGIN.',
    social: 'Sichtbare Profile, nur zusammen mit dem Herausgeber (Allgemeines SEO), auf der Startseite und mit WEBSITE_ORIGIN.',
    languages: 'Hreflang-Links mit WEBSITE_ORIGIN für jede Sprache, in der die Seite eine Adresse hat; og:locale nennt die Sprache der jeweiligen Seite.',
};
