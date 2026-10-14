/** Uses text-only DOM construction for config-owned labels and metadata summaries. */
export class ContentView {
    constructor(root) { this.root = root; this.pages = []; }
    get(id) { return this.root.querySelector(`#content-${id}`); }
    overview(data) {
        this.pages = data.pages;
        this.get('overview').hidden = data.pages.length === 0;
        this.get('empty').hidden = data.pages.length !== 0;
        this.get('empty-message').textContent = data.configured ? 'Noch keine Seiten in der Inhaltskonfiguration definiert.' : 'Noch keine Inhaltskonfiguration vorhanden. Dein Website-Entwickler kann config/cms.json bereitstellen.';
        this.filter();
    }
    filter() {
        const term = this.get('search').value.trim().toLocaleLowerCase();
        const pages = this.pages.filter(page => `${page.label} ${page.path || ''} ${page.title}`.toLocaleLowerCase().includes(term));
        this.get('pages').replaceChildren();
        for (const page of pages) {
            const item = document.createElement('li'); const link = document.createElement('a');
            link.href = `#content/${page.key}`; link.dataset.contentPage = page.key; link.className = 'content-page-link';
            const name = document.createElement('span'); name.className = 'content-page-name'; name.textContent = page.label;
            const info = document.createElement('span'); info.className = 'general-hint';
            info.textContent = `${page.path || 'Kein Pfad in dieser Sprache'} · ${page.sectionCount} Abschnitte · ${page.hasDraft ? 'Metadaten-Entwurf vorhanden' : 'Noch kein Metadaten-Entwurf'}`;
            link.append(name, info); item.append(link); this.get('pages').append(item);
        }
        this.get('count').textContent = `${pages.length} von ${this.pages.length} Seiten`;
        this.get('no-results').hidden = pages.length !== 0;
    }
    detail(data) {
        this.get('detail').hidden = false;
        this.get('current').textContent = this.get('title').textContent = data.label;
        this.get('path').textContent = data.path || 'Kein Website-Pfad für diese Sprache konfiguriert.';
        this.get('language').textContent = `Inhaltssprache: ${data.locale}`;
        this.get('sections').replaceChildren();
        for (const section of data.sections) {
            const item = document.createElement('li'); const link = document.createElement('a');
            link.className = 'content-page-link'; link.href = `#content/${data.key}/sections/${section.key}`;
            link.dataset.contentPage = data.key;
            link.textContent = `${section.label} · ${section.elementCount} Elemente`;
            item.append(link); this.get('sections').append(item);
        }
        this.get('sections-empty').hidden = data.sections.length !== 0;
        this.get('posts').hidden = !data.postsEnabled;
    }
    section(data, key) {
        const section = data.sections.find(item => item.key === key);
        if (!section) throw Object.assign(new Error('Dieser Abschnitt ist nicht mehr in der Config enthalten. Bitte zur Seite zurückkehren und einen verfügbaren Abschnitt wählen.'), { status: 404 });
        this.get('page-back').textContent = data.label;
        this.get('current').textContent = this.get('section-title').textContent = section.label;
        this.get('section-context').textContent = `${data.label} · Inhaltssprache: ${data.locale}`;
        this.get('section-elements').replaceChildren();
        for (const element of section.elements) this.element(element);
        this.get('section-empty').hidden = section.elements.length !== 0;
        this.get('section').hidden = false;
        this.get('section-title').focus();
    }
    element(element) {
        const types = { text: 'Text', number: 'Zahl', date: 'Datum', image: 'Bild', video: 'Video', image_series: 'Bilderserie', link: 'Link', container: 'Container' };
        const item = document.createElement('li'); item.className = 'content-section-row';
        const label = document.createElement('span'); label.className = 'content-page-name'; label.textContent = element.label;
        const info = document.createElement('span'); info.className = 'general-hint';
        info.textContent = types[element.type] || 'Element';
        if (element.type === 'container') info.textContent += ` · ${element.elementCount} Elemente${element.repeatable ? ' · Wiederholbar' : ''}`;
        item.append(label, info); this.get('section-elements').append(item);
    }
}
