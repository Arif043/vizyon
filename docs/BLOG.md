# Blog pro Seite

## Konfiguration

Jede Seite und Unterseite kann ein Blog-Thema definieren:

```json
"journal": {
    "label": "Gartenjournal",
    "order": 2,
    "path": "/wissen/garten",
    "blog": {
        "topic": "gartenjournal", "label": "Gartenjournal",
        "elements": {
            "title": { "type": "text", "label": "Beitragstitel", "order": 0 },
            "excerpt": { "type": "text", "label": "Kurzbeschreibung", "order": 1, "multiline": true },
            "cover": { "type": "image", "label": "Titelbild", "order": 2 }
        }
    },
    "sections": {}
}
```

`topic` ist ein stabiler Schlüssel (`a-z`, Ziffern und Unterstriche, maximal 80
Zeichen). Das Label ist frei änderbar. „Blog“ ist eine eigenständige Section direkt
unterhalb von „Abschnitte“, kein Eintrag innerhalb der Abschnittsliste.
`#content/journal/blog` öffnet die Liste, `/posts/new` den neuen Beitrag
und `/posts/<id>` einen vorhandenen Entwurf.

Die bisherige Form `posts: {"enabled": true}` bleibt unterstützt; der Seiten-Key
wird dann als Thema verwendet. Neue Configs verwenden `blog`. Normale Abschnitte
können unabhängig davon ebenfalls den Key `blog` verwenden. Alte Links unter
`/sections/blog` werden weitergeleitet, sofern kein echter Abschnitt dieses Namens
existiert. Der Blog zählt nicht zur Anzahl der Seitenabschnitte.

## Bearbeitung und Sicherheit

Administratoren und Redakteure können anlegen, bearbeiten und nach Bestätigung
löschen und veröffentlichen. Moderatoren erhalten lediglich Beitragskontext für
die Kommentarmoderation, keinen Editorinhalt. **Nur der Quill-Inhalt ist fest**.
`blog.elements` definiert sämtliche zusätzlichen Eingaben pro Beitrag mit denselben
acht Elementtypen, Labels, Reihenfolgen, Validierungen und Container-Regeln wie
Abschnitte. Ohne `elements` gibt es nur den Editor. Titel und Kurzbeschreibung
sind keine Pflichtbestandteile; die Beispiel-Config definiert sie ausdrücklich.
Der Beitragstitel kommt vorrangig aus dem konfigurierten Textfeld `title`, sonst
aus dem ersten nichtleeren Textfeld oder dem Anfang des Editorinhalts.
Es gibt weiterhin kein zusätzliches fest eingebautes Titel-Eingabefeld.
Quill 2.0.3 (100.000 Textzeichen) wird lokal ausgeliefert und erst beim Öffnen eines
Beitrags geladen; kein Laufzeit-CDN. Die native, beschriftete Toolbar unterstützt
Fett/Kursiv/Unterstrichen/Durchgestrichen, H2/H3, Listen, Zitate und Links.
Beliebiges HTML sowie Bild-/Video-Embeds sind nicht erlaubt. Medien bleiben im
vorhandenen, optimierten Medien-Workflow.

Feldwerte und Editorinhalt werden gemeinsam gespeichert. Neue Bilder/Videos
werden vor dem Datenbank-Commit optimiert, ohne Originalarchiv. Ersetzte oder
beim Löschen des Beitrags unreferenzierte Medien werden vollständig entfernt;
geteilte Referenzen schützen Dateien. Bei Fehlern bleiben alte Daten/Medien erhalten.
Entwürfe dürfen unvollständig sein; Konfigurationsänderungen dürfen keine noch
gespeicherten Felder stillschweigend entfernen.

Alte Titel-/Kurzbeschreibungswerte bleiben erhalten und werden in entsprechende
`title`-/`excerpt`-Textfelder übernommen, wenn diese explizit konfiguriert sind.
Die bisherigen DB-Spalten bleiben für diese verlustfreie Übernahme bestehen,
sind aber keine fest eingebauten Eingabefelder mehr.

`bodyDelta` speichert ein vollständiges Quill-Dokument als JSON. Der Server
akzeptiert nur Text-Inserts und erlaubte Formatierungen; keine retain/delete-
Operationen, unsicheren URLs oder Embeds. Maximal 10.000 Operationen und 2 MiB
serialisiertes JSON. `body` wird daraus als Klartext abgeleitet. Alte Beiträge
mit `bodyDelta: null` werden unverändert als Klartext in Quill geladen. Speichern
über einen alten Klartext-Client ersetzt die Formatierung bewusst durch Klartext.
`RichTextRenderer` erzeugt ausschließlich escaped Text und erlaubte HTML-Tags;
Frontend-Adapter dürfen gespeicherte Strings niemals als ungeprüftes HTML ausgeben.

Alle Aktionen erfolgen mit nativer Fetch-API ohne Seitenreload. Lade-, Leer-,
Fehler-/Wiederholen- und Erfolgszustände sind vorhanden. Ungespeicherte Änderungen
werden vor Navigation/Sprachwechsel geschützt; Feldfehler erhalten Eingaben.
Version und Config-Hash verhindern versehentliches Überschreiben bei Konflikten.

## Veröffentlichung

„Speichern“ übernimmt Editorinhalt und konfigurierte Elemente unmittelbar auf die
Website, ausschließlich für die ausgewählte Sprache. Neue Beiträge sind nach
erfolgreichem Speichern sichtbar; spätere Speicherungen aktualisieren sie direkt.
„Ausblenden“ und „Anzeigen“ bleiben bestätigte Sichtbarkeitsaktionen. Die alten
`publish`-/`unpublish`-Endpunkte bleiben kompatibel, sind aber kein Pflichtschritt.
Administrator-/Redakteurzugang, CSRF-, Versions- und Config-Prüfung bleiben bestehen.

Speichern verlangt nichtleeren Editorinhalt, `required`-Felder, `minInstances`
und `validation.minItems` gemäß Config. Optimierungen erfolgen vor der atomaren
Übernahme. Fehler erhalten Eingaben und den bisherigen öffentlichen Stand.
Ersetzte, nicht mehr referenzierte Medien werden nach erfolgreichem Speichern gelöscht.

Website-Integrationen injizieren `Vizyon\Feature\Blog\Service\PublishedBlog`
und verwenden `posts($pageKey, $locale, $offset = 0, $limit = 50)` nach der
Sprachauflösung durch den Frontend-Router. Die Ausgabe enthält ausschließlich
veröffentlichte Snapshots mit `elements`, `body`, `bodyDelta`, sicherem `bodyHtml`,
`publishedAt` und Medien – niemals neuere Entwürfe oder administrative Versionen.
Kein öffentliches REST-API wird automatisch freigeschaltet.

Ohne eigenen Dienst genügt für eine Übersichtsseite `'listPosts' => true` am Seiteneintrag
in `config/website.php`: Das Template erhält dann `$blogPosts` mit den 50 neuesten
veröffentlichten Beiträgen (gleiche Form wie `posts()`), Links über
`$websiteRouter->postUrl($pageKey, $item['slug'], $locale)`. Beitragsseiten und Seiten
ohne die Option lesen keine Liste.

## Beitragsseiten und URLs

Jeder veröffentlichte Beitrag ist eine Unterseite der jeweiligen Themenseite:
`/journal/gaerten-im-fruehjahr` bzw. `/de/journal/gaerten-im-fruehjahr`.
Auch verschachtelte Themenpfade und übersetzte Themenpfade funktionieren.
Der `topic`-Key identifiziert Inhalte; der öffentliche Elternpfad stammt aus
dem Frontend-Router. `WebsiteRouter::postUrl($pageKey, $slug, $locale)` erzeugt
die URL einschließlich des dynamischen Sprachpräfixes, aber ohne Deployment-Basispfad.

Der Titel wird beim Speichern in einen sicheren ASCII-Slug umgewandelt:
Leerzeichen/Sonderzeichen werden Bindestriche, Umlaute `ae`/`oe`/`ue`, `ß` wird `ss`.
Gleiche Titel innerhalb einer Seite/Sprache erhalten `-2`, `-3` usw.
Konfigurierte Unterseiten, Infrastrukturpfade und Sprachwurzel-Aliasse bleiben frei.
Nach dem Speichern einer Titeländerung leiten frühere Slugs mit HTTP 301 direkt
auf den aktuellen Slug weiter. Unspeicherte Eingaben verändern keine URL.
Zurückziehen deaktiviert alle Beitrags-URLs; Löschen entfernt auch die URL-Historie.

`PublishedBlog::post($pageKey, $locale, $slug)` lädt nur die veröffentlichte
Fassung und liefert auch bei einem historischen Slug den aktuellen `slug`.
Der Core-Website-Router löst zuerst exakte konfigurierte Seiten auf und erst
danach Beiträge. Präfix-/Themenrouting bleibt dateibasiert; für einen passenden
Beitragsaufruf werden URL-Reservierung und veröffentlichter Inhalt aus der DB gelesen.

Website-Templates erhalten für Beitragsseiten `blogPost` mit `title`, `bodyHtml`,
`elements`, `media` und `slug`. Optional kann `config/website.php` pro Themenseite
`'postTemplate' => 'website/post'` festlegen; andernfalls wird das Seitentemplate
verwendet. Eigene `WebsiteService`-Instanzen injizieren zusätzlich
`WebsiteBlogRouter` als letzten Konstruktorparameter. Der optionale Inhaltsprovider
erhält einen dritten Parameter `?array $post`, um Übersichts- und Detaildaten zu trennen.
Die Beispielwebsite enthält Übersicht, Detailansicht und Zurücklink bereits.
Kanonische Head-Links beziehen sich auf den Beitrag; ohne Übersetzungszuordnung
werden keine fremdsprachigen Beitrags-Alternativen erfunden.

Doctrine speichert Beiträge in `cms_blog_posts`, getrennt nach Seiten-Key,
Thema und Sprache. Gleiche Themen auf verschiedenen Seiten teilen keine Beiträge.
Config-Entfernung oder Umbenennung löscht keine Daten, ordnet sie aber auch nicht
automatisch neu zu. Solche Änderungen benötigen eine bewusste Inhaltsmigration.
Listen liefern höchstens 50 Zusammenfassungen ohne Beitragstext; Pagination
erfolgt per `offset`. Schreibzugriffe benötigen Sitzung und CSRF-Token.

## API und Installation

Unter `/api/v1/admin/content/{key}/blog`:

- `GET ?locale=de-DE&offset=0`: Beitragsliste.
- `POST`: Beitrag anlegen (`version: 0`, `schemaHash`, `elements`, `bodyDelta`).
- `GET /{id}?locale=de-DE`: Beitrag laden.
- `POST /{id}?locale=de-DE`: aktualisieren mit der geladenen Version.
- `POST /{id}/delete?locale=de-DE`: löschen mit `version` und `schemaHash`.
- `POST /{id}/publish?locale=de-DE`: gespeicherten Entwurf veröffentlichen/aktualisieren.
- `POST /{id}/unpublish?locale=de-DE`: Veröffentlichung zurückziehen.

Veröffentlichungsaktionen akzeptieren nur `version` und `schemaHash`, keine
Dateien oder ungespeicherten Felder. Administrative Antworten enthalten
`status` (`draft`/`published`), `publishedAt` und `hasUnpublishedChanges`.

Dateien werden als Multipart-Felder `f0` bis `f19` übertragen; `payload` enthält
die JSON-Metadaten samt Editorinhalt und Elementwerten. Datei-Platzhalter nutzen
`{"upload":"f0"}`. Ohne Dateien akzeptiert die API weiterhin JSON. Top-Level-
`title` und `excerpt` entfallen; sie gehören ausschließlich in `elements`, sofern
die Config solche Felder definiert. Antworten enthalten `post.elements` und
eine stets listenförmige `post.media`-Liste.

Die Migrationen bis `Version20261022090000` zuerst mit exportierter
`DATABASE_WRITE_URL` über `composer migrate` ausführen. Bei Paketinstallationen danach
`composer assets` im Website-Projekt ausführen. Die neue nullable JSON-Spalte
verändert keine bestehenden Texte. Die zusätzliche nullable `elements`-JSON-Spalte
und `cms_blog_post_media` verwalten die konfigurierten Werte. Tests: `composer test:blog`,
`composer test:blog-richtext`, `composer test:blog-migration` und
`composer test:blog-elements`, `composer test:blog-publication`, `composer test:blog-urls` und `node --test tests/blog*.mjs`.
Migration `20261019090000` repariert den notwendigen `DEFAULT 1` des
Versionsfelds für MariaDB. Migration `20261020090000` ergänzt nullable
Publikationsdaten und einen Scope-/Datumsindex. Vorhandene Beiträge bleiben Entwürfe.
Migration `20261021090000` ergänzt Slugs und `cms_blog_post_paths`, einschließlich
einer wiederanlaufbaren Übernahme bereits veröffentlichter Titel. Entwurfsfassungen
werden dadurch weder verändert noch veröffentlicht.
Migration `20261022090000` ergänzt die optionalen moderierten Kommentare;
weitere Installationstests und API-Details stehen in [COMMENTS.md](COMMENTS.md).

Ein zusätzlicher Browser-Test verwendet eine isolierte Chrome-Instanz mit
Remote-Debugging (nicht das persönliche Browserprofil):
`QUILL_CDP_URL=http://127.0.0.1:<debug-port> node tests/browser/quill.mjs`.
Er prüft das echte Quill, Formatierungs-Rundreise, Nur-Lesen-Modus, getrennte
Undo-Historie und Layout/Touch-Ziele bei 375 und 1440 CSS-Pixeln.
Für eine bereits veröffentlichte Beitragsseite prüft
`BROWSER_CDP_URL=http://127.0.0.1:<debug-port> BLOG_TEST_PATH=/de/journal/mein-titel node tests/browser/blog-page.mjs`
die echte Navigation, kanonische URL, den Zurücklink und Layouts bei 320–1440
CSS-Pixeln. Dieser Test liest nur; er legt keine Inhalte oder Benutzer an.

Die Beispielwebsite zeigt im Blog nur veröffentlichte Fassungen. Ihre
Seitenabschnitte bleiben lokale Entwurfsvorschauen; Loopback-Sperre, `no-store`
und `noindex` bleiben deshalb bestehen. Ob Besucher kommentieren dürfen und ob
eine Freigabe nötig ist, wird ausschließlich pro Beitrag im CMS eingestellt.
Standard ist „Mit Freigabe veröffentlichen“. Siehe [COMMENTS.md](COMMENTS.md).
