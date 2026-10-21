# Inhalt – Seiten, Abschnitte und Veröffentlichung

## Implementierter Umfang

`/admin#content` ersetzt den Tab „Seiten“. Alte Links mit `#pages` bleiben
kompatibel. Die Übersicht liest Seiten aus `config/cms.json`, sortiert nach
`order` und bietet eine Suche. `#content/<pageKey>` öffnet die Seitendetails
per Fetch, ohne Dokument-Neuladen.

Bearbeitbar sind ein konfigurierter Seitentitel und direkte Textfelder eines
SEO-Einzelcontainers. Leere Titel verwenden den Website-Standardtitel.
Seitentitel und SEO erscheinen als einheitliche Einstellungszeilen mit
Zusammenfassung und „Titel bearbeiten“-/„SEO-Einstellungen“-Button.
Die Felder öffnen sich in responsiven Dialogen wie unter „Allgemein“;
Schließen erhält Eingaben und ist während des Speicherns gesperrt. Titel und
SEO werden weiterhin gemeinsam gespeichert. Fehler öffnen bei Bedarf den
Dialog und verlinken das betroffene Feld; Meldungen bleiben im aktiven Editor.
Abschnitte sind anklickbar und öffnen `#content/<pageKey>/sections/<sectionKey>`.
Die Abschnittsansicht erzeugt die Eingabemasken rekursiv nach `order`, mit Labels,
Hilfetexten und konfigurierten Regeln; siehe [ELEMENT-FORMS.md](ELEMENT-FORMS.md).
„Abschnitt speichern“ übernimmt Werte und fertig optimierte Medien als
sprachabhängigen Entwurf in der Datenbank, ohne Veröffentlichung.
Breadcrumb, Browser-Zurück und direkte Links erhalten die Inhaltssprache.
Leere oder entfernte Abschnitte zeigen Hinweise und einen Weg zurück zur Seite.
Die Navigation lädt die bestehenden Seitendetails per Fetch; deren `sections`
enthalten `elements`-Zusammenfassungen, rekursive `definitions` und `values`.
Ein eigener Abschnitts-Schreibendpunkt speichert mit Versions-/Config-Prüfung.
Beiträge und Kommentare besitzen eigene implementierte Abläufe, siehe [BLOG.md](BLOG.md)
und [COMMENTS.md](COMMENTS.md). Speichern erzeugt immer einen Entwurf.
„Veröffentlichen“ in der Seitendetailansicht übernimmt Titel, SEO und sämtliche
Abschnitte gemeinsam für die gewählte Sprache. Pflichtfelder und Medien werden
erneut validiert. „Zurückziehen“ entfernt die öffentliche Fassung und erhält
den Entwurf. Eine neuere gespeicherte Änderung kann erneut veröffentlicht werden.
Es gibt keinen gesonderten Button „Veröffentlichung aktualisieren“.

Öffentliche Websites lesen ausschließlich `CmsReader::page($key, $locale)`.
Unveröffentlichte Seiten ergeben `null`. Die Website-Routen bleiben separat
definiert; die CMS-Veröffentlichung legt keine neuen PHP-Templates oder Routen an.
Veröffentlichte Medien bleiben während Entwurfsänderungen geschützt. Erst wenn
keine Entwurfs- oder öffentliche Fassung sie mehr referenziert, werden sie gelöscht.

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

## Sprachen und Berechtigungen

Eine aktive Website-Sprache unter „Allgemein“ ist vor der Bearbeitung nötig.
Die Sprachauswahl im Header bestimmt den Bearbeitungskontext; Entwürfe werden
je Seite und Sprache getrennt in `cms_page_drafts` gespeichert.
Nur Administratoren dürfen Seitentitel, Seiten-SEO und Abschnitte bearbeiten.
Redakteure und Moderatoren sehen ausschließlich Blog-Themen in der Übersicht,
ohne Abschnittswerte, Seitenentwürfe oder zugehörige Medien. Beiträge haben
unabhängige Rechte: Administratoren und Redakteure bearbeiten sie; Moderatoren
erhalten lediglich den Kontext für die Kommentarmoderation.
Die Rechteprüfung erfolgt serverseitig, Schreibzugriffe benötigen CSRF.

## API und Konflikte

- `GET /api/v1/admin/content`: Seitenübersicht.
- `GET /api/v1/admin/content/{key}?locale=de-DE`: Seitendetails.
- `POST /api/v1/admin/content/{key}?locale=de-DE`: Entwurf speichern.
- `POST /api/v1/admin/content/{key}/sections/{section}?locale=de-DE`: Abschnitt mit Medien speichern.
- `POST /api/v1/admin/content/{key}/publish?locale=de-DE`: gespeicherte Seite veröffentlichen.
- `POST /api/v1/admin/content/{key}/unpublish?locale=de-DE`: öffentliche Fassung zurückziehen.

Veröffentlichungsaktionen akzeptieren nur `{version, schemaHash}`; Inhalte und
Dateien müssen vorher gespeichert werden. Die Oberfläche schützt ungespeicherte
Eingaben, bestätigt Aktionen und zeigt Lade-/Fehler-/Erfolgszustände. Fehler in
Abschnitten verlinken die zugehörige Bearbeitungsansicht.

Der JSON-Schreibvertrag enthält `title`, `seo`, `version` und `schemaHash`.
Veraltete Entwürfe oder eine geänderte Config ergeben HTTP 409, ungültige Werte
HTTP 422 mit Feldfehlern. Die Oberfläche erhält Eingaben und bietet bewusstes
Neuladen an; ungespeicherte Änderungen werden beim Verlassen bestätigt.
Leere Entwurfswerte sind auch bei später erforderlichen Feldern erlaubt.

## Einrichtung und Tests

Vor dem Einsatz Datenbank sichern und `composer migrate -- --no-interaction`
ausführen. Die additive Migration erstellt nur die neue Entwurfstabelle.
`composer test:content` testet die API mit isolierter SQLite-Datenbank;
`node --test tests/content-ui.mjs tests/content-sections.mjs` prüft AJAX-Zustände,
Abschnittsnavigation und Entwurfsschutz.
