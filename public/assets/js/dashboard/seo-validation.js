export const fields = { description: 'seo-description-field', author: 'seo-author', robots: 'seo-robots',
    ogSiteName: 'seo-site-name', twitterCard: 'seo-twitter-card', twitterSite: 'seo-twitter-site',
    titleTemplate: 'seo-title-template', websiteName: 'seo-website-name', websiteAlternateName: 'seo-website-alternate-name',
    publisherName: 'seo-publisher-name', previewAlt: 'seo-preview-alt', googleVerification: 'seo-google-verification' };
export const localized = ['description', 'titleTemplate', 'ogSiteName', 'websiteName', 'websiteAlternateName', 'previewAlt'];
const limits = { description: 500, author: 200, robots: 32, ogSiteName: 200, twitterCard: 32, twitterSite: 16,
    titleTemplate: 300, websiteName: 200, websiteAlternateName: 200, publisherName: 200, previewAlt: 300, googleVerification: 256 };

/** Early UX feedback only; server-side validation remains authoritative. */
export function validateSeo(values) {
    const errors = validateValues(values);
    for (const [locale, translation] of Object.entries(values.translations || {})) {
        for (const [key, message] of Object.entries(validateValues(translation))) errors[`translations.${locale}.${key}`] = message;
    }
    return errors;
}

function validateValues(input) {
    const errors = {};
    const values = Object.fromEntries(Object.keys(fields).map(key => [key, (input[key] || '').replace(/[\r\n\t]+/g, ' ').trim()]));
    for (const [key, limit] of Object.entries(limits)) {
        if ([...values[key]].length > limit) errors[key] = `Maximal ${limit} Zeichen erlaubt.`;
        if (/[\p{C}<>]/u.test(values[key])) errors[key] = key === 'googleVerification'
            ? 'Nur den Verifizierungscode einfügen, nicht den vollständigen HTML-Tag.' : 'Bitte nur Text ohne HTML-Tags oder Steuerzeichen eingeben.';
    }
    if (!['', 'index, follow', 'index, nofollow', 'noindex, follow', 'noindex, nofollow'].includes(values.robots)) errors.robots = 'Bitte eine der angebotenen Suchmaschinen-Regeln auswählen.';
    if (!['', 'summary', 'summary_large_image'].includes(values.twitterCard)) errors.twitterCard = 'Bitte eine der angebotenen Vorschauarten auswählen.';
    if (values.twitterSite && !/^@[A-Za-z0-9_]{1,15}$/.test(values.twitterSite)) errors.twitterSite = 'Mit @ beginnen, danach 1–15 Buchstaben, Ziffern oder Unterstriche; keine URL.';
    if (values.googleVerification && !/^[A-Za-z0-9_-]+$/.test(values.googleVerification)) errors.googleVerification ||= 'Nur den Code aus content einfügen: Buchstaben, Ziffern, Unterstriche und Bindestriche.';
    if (values.titleTemplate && (!values.titleTemplate.includes('{Seitentitel}') || /[{}]/.test(values.titleTemplate.replaceAll('{Seitentitel}', '').replaceAll('{Website-Name}', '')))) {
        errors.titleTemplate = 'Bitte {Seitentitel} einfügen. Erlaubt sind nur {Seitentitel} und {Website-Name}, z. B. {Seitentitel} – {Website-Name}.';
    }
    return errors;
}
