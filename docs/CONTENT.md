# Inhalt – Seiten, Abschnitte und Veröffentlichung

## Implementierter Umfang

`/admin#content` ersetzt den Tab „Seiten“. Alte Links mit `#pages` bleiben
kompatibel. Die Übersicht liest Seiten aus `config/cms.json`, sortiert nach
`order` und bietet eine Suche. `#content/<pageKey>` öffnet die Seitendetails
per Fetch, ohne Dokument-Neuladen.

Bearbeitbar sind ein konfigurierter Seitentitel und direkte Textfelder eines
SEO-Einzelcontainers. Leere Titel verwenden den Website-Standardtitel.
Seitentitel und SEO erscheinen als einheitliche Einstellungszeilen mit
Zusammenfassung als Navigationszelle mit Pfeil.
Die Felder öffnen sich als eingeschobene Seite wie unter „Allgemein“
(`#content/<seite>/title|seo`);
Schließen erhält Eingaben und ist während des Speicherns gesperrt. Titel und
SEO werden weiterhin gemeinsam gespeichert. Fehler öffnen bei Bedarf den
Dialog und verlinken das betroffene Feld; Meldungen bleiben im aktiven Editor.
Abschnitte sind anklickbar und öffnen `#content/<pageKey>/sections/<sectionKey>`.
Die Abschnittsansicht erzeugt die Eingabemasken rekursiv nach `order`, mit Labels,
Hilfetexten und konfigurierten Regeln; siehe [ELEMENT-FORMS.md](ELEMENT-FORMS.md).
„Abschnitt speichern“ übernimmt Werte und fertig optimierte Medien sofort auf
die Website, ausschließlich für den gewählten Abschnitt und die Inhaltssprache.
Breadcrumb, Browser-Zurück und direkte Links erhalten die Inhaltssprache.
Leere oder entfernte Abschnitte zeigen Hinweise und einen Weg zurück zur Seite.
Die Navigation lädt die bestehenden Seitendetails per Fetch; deren `sections`
enthalten `elements`-Zusammenfassungen, rekursive `definitions` und `values`.
Ein eigener Abschnitts-Schreibendpunkt speichert mit Versions-/Config-Prüfung.
Beiträge und Kommentare besitzen eigene implementierte Abläufe, siehe [BLOG.md](BLOG.md)
und [COMMENTS.md](COMMENTS.md). Speichern übernimmt Änderungen direkt.
Die bisherigen Veröffentlichungsendpunkte bleiben als Kompatibilitäts- und
Sichtbarkeitsaktionen verfügbar. „Anzeigen“ übernimmt Titel, SEO und sämtliche
Abschnitte gemeinsam für die gewählte Sprache. Pflichtfelder und Medien werden
erneut validiert. „Ausblenden“ entfernt die öffentliche Fassung und erhält
die gespeicherten Werte. Es gibt keinen getrennten Veröffentlichungs-Workflow.

Öffentliche Websites lesen ausschließlich `CmsReader::page($key, $locale)`.
Für bequemes Auslesen stellt die [Komfort-API](CONTENT-API.md) automatisch
`$content` in Website-Templates bereit: Texte, Links, verschachtelte Container
und responsive Medien ohne eigene Adapter oder zusätzliche Datenbankabfragen.
Unveröffentlichte Seiten ergeben `null`. Die Website-Routen bleiben separat
definiert; die CMS-Veröffentlichung legt keine neuen PHP-Templates oder Routen an.
Überschriebene Medien werden nach erfolgreicher Übernahme vollständig gelöscht,
sofern keine anderen gespeicherten Inhalte sie noch referenzieren.

## Konfiguration

Die lokale `config/cms.json` enthält derzeit eine Testkonfiguration; der
Website-Starter beginnt weiterhin leer. Minimalbeispiel:

```json
{
  "schemaVersion": 1,
  "revision": "website-1",
  "general": {},
  "content": {
    "home": {
      "label": "Startseite",
      "order": 0,
      "path": "/",
      "title": {
        "type": "text",
        "label": "Seitentitel",
        "order": 0,
        "validation": { "maxLength": 200 }
      },
      "sections": {}
    }
  }
}
```

Der Katalog prüft Dateiformat, Seitenpfade, Schlüssel, Reihenfolgen und
unterstützte Metadaten-Definitionen; maximal 1 MiB und 1.000 Seiten.
Der rekursive Elementinterpreter und der Wertvertrag stehen in
[CONFIGURATION.md](CONFIGURATION.md).
`config/website.php` bleibt die separate Registrierung öffentlicher Routen und
Templates. Änderungen an `cms.json` veröffentlichen keine Website-Routen.

### Funnel-Vorlagen

Eine Seite kann wie `blog` einen Block `funnel` mit `label` und `elements` tragen. Seine Felder füllt jeder
Aufhänger eines Funnels, siehe [FUNNELS.md](FUNNELS.md#funnel-vorlagen).

### Felder entfernen

Entfernt man ein Feld aus `cms.json`, für das schon ein Wert gespeichert ist,
lehnt Vizyon das Speichern dieses Abschnitts ab (`409 content_config_changed`,
„Gespeicherte Elemente fehlen in der Config“). So geht kein Inhalt still verloren.
Nach dem Entfernen räumt `vendor/bin/vizyon content:prune` die gespeicherten
Werte auf, auch in Containern:

- Ohne Option ist es ein Testlauf: Er listet je Seite, Sprache und Abschnitt,
  was entfernt würde, und ändert nichts.
- `--apply` entfernt die Werte aus Bearbeitungsstand und öffentlicher Fassung
  in einer Transaktion. Vorher die Datenbank sichern.
- Werte, die noch auf Medien verweisen, bleiben und werden gemeldet; ihre
  Abschnitte bleiben gesperrt, bis die Medien bewusst entfernt sind.
- Seiten und Abschnitte, die nicht mehr in `cms.json` stehen, bleiben unberührt.
  Das Veröffentlichungsdatum (Sitemap `lastmod`) ändert sich nicht, weil sich
  für Besucher nichts ändert.

Der Befehl betrifft nur Seitenabschnitte, nicht allgemeine Inhalte, Popups oder
Blogbeiträge.

### Startinhalte importieren

Eine Website kann ihre Startinhalte mitbringen: die Texte, die beim ersten
Einrichten in den Abschnitten stehen sollen. `vendor/bin/vizyon content:import`
überträgt sie ins CMS. Sie liegen im Website-Projekt unter
`content/<seite>.<sprache>.json`, zum Beispiel `content/home.de-DE.json`:

```json
{
  "title": "Startseite · Beispiel",
  "seo": { "description": "Was die Seite bietet." },
  "sections": {
    "hero": {
      "heading": "Willkommen",
      "photo": { "file": "resources/bilder/team.jpg", "alt": "Das Team" },
      "box": { "note": "Ein fester Container ist ein Objekt." },
      "items": [ { "title": "Eins", "tags": [ { "text": "a" } ] } ]
    }
  }
}
```

- Die Datei enthält nur Werte. Listen (wiederholbare Container) sind Arrays,
  auch verschachtelt; ihre Instanz-IDs vergibt Vizyon. Von der Config
  vorgegebene Instanzen behalten ihre IDs, in ihrer Reihenfolge.
- Bilder und Videos stehen als `{"file": "pfad", "alt": "…"}`, optional mit
  `"mobile": {"file": …}`; Bilderserien als Liste davon. Pfade sind relativ zum
  Website-Projekt. Vizyon optimiert sie wie beim Hochladen; die Datei bleibt liegen.
- Gefüllt werden nur leere Abschnitte, ein leerer Titel und leere SEO-Felder.
  Was im CMS steht, bleibt unverändert; ein zweiter Lauf ändert also nichts.
- Ohne Option ist es ein Testlauf, der auflistet, was gefüllt würde.
  `--apply` speichert. Jeder Abschnitt wird einzeln gespeichert, mit derselben
  Prüfung wie im Dashboard, und ist sofort öffentlich. Ein ungültiger Abschnitt
  wird mit Feld und Grund gemeldet, bleibt leer und hält die übrigen nicht auf.
- `--page=SEITE` (mehrfach möglich) beschränkt den Lauf auf einzelne Seiten.
  Gespeichert wird im Namen des ersten aktiven Benutzers, der die Website
  bearbeiten darf, oder mit `--user=BENUTZER` im Namen dieses Benutzers.
- Wie die Migrationen braucht der Befehl kein Passwort und keine HTTP-Verbindung,
  nur die Datenbank aus der `.env`. Eine Installation ohne Terminal auf dem Server
  führt ihn von einem Rechner aus, dessen `.env` auf die Produktionsdatenbank zeigt.
  Die Einrichtung (erster Benutzer, Sprache) muss abgeschlossen sein.

## Sprachen und Berechtigungen

Eine aktive Website-Sprache unter „Allgemein“ ist vor der Bearbeitung nötig.
Die Sprachauswahl im Header bestimmt den Bearbeitungskontext; Werte werden
je Seite und Sprache getrennt gespeichert. Die bestehenden Tabellennamen
`cms_page_drafts` und `cms_page_draft_media` bleiben aus Kompatibilitätsgründen erhalten.
Es gibt keine automatische Freigabe bisheriger Altentwürfe: Nur bewusstes Speichern
übernimmt den jeweils bearbeiteten Bereich. Lesen oder Migration veröffentlichen nichts.
Nur Administratoren dürfen Seitentitel, Seiten-SEO und Abschnitte bearbeiten.
Redakteure und Moderatoren sehen ausschließlich Blog-Themen in der Übersicht,
ohne Abschnittswerte, Seitenentwürfe oder zugehörige Medien. Beiträge haben
unabhängige Rechte: Administratoren und Redakteure bearbeiten sie; Moderatoren
erhalten lediglich den Kontext für die Kommentarmoderation.
Die Rechteprüfung erfolgt serverseitig, Schreibzugriffe benötigen CSRF.

## API und Konflikte

- `GET /api/v1/admin/content`: Seitenübersicht.
- `GET /api/v1/admin/content/{key}?locale=de-DE`: Seitendetails.
- `POST /api/v1/admin/content/{key}?locale=de-DE`: Titel und SEO speichern und sofort übernehmen.
- `POST /api/v1/admin/content/{key}/sections/{section}?locale=de-DE`: Abschnitt mit Medien speichern.
- `POST /api/v1/admin/content/{key}/publish?locale=de-DE`: gespeicherte Seite veröffentlichen.
- `POST /api/v1/admin/content/{key}/unpublish?locale=de-DE`: öffentliche Fassung zurückziehen.

Veröffentlichungsaktionen akzeptieren nur `{version, schemaHash}`; Inhalte und
Dateien müssen vorher gespeichert werden. Die Oberfläche schützt ungespeicherte
Eingaben, bestätigt Aktionen und zeigt Lade-/Fehler-/Erfolgszustände. Fehler in
Abschnitten verlinken die zugehörige Bearbeitungsansicht.

Der JSON-Schreibvertrag enthält `title`, `seo`, `version` und `schemaHash`.
Veraltete Versionen oder eine geänderte Config ergeben HTTP 409, ungültige Werte
HTTP 422 mit Feldfehlern. Die Oberfläche erhält Eingaben und bietet bewusstes
Neuladen an; ungespeicherte Änderungen werden beim Verlassen bestätigt.
Pflichtfelder gelten beim Speichern für den bearbeiteten Bereich. Andere, noch
nicht ausgefüllte Abschnitte blockieren nicht die erste Speicherung eines Abschnitts.

## Einrichtung und Tests

Vor dem Einsatz Datenbank sichern und `composer migrate -- --no-interaction`
ausführen. Die additive Migration erstellt nur die neue Entwurfstabelle.
`composer test:content` testet die API mit isolierter SQLite-Datenbank;
`node --test tests/content-ui.mjs tests/content-sections.mjs` prüft AJAX-Zustände,
Abschnittsnavigation und Entwurfsschutz.
