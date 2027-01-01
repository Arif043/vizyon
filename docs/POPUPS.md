# Popups und Kampagnen

## Inhalt und Verwaltung

„Popups“ ist ein eigener CMS-Bereich. Eine Kampagne enthält genau ein Popup in
einer Inhaltssprache. Ausschließlich Administratoren können Kampagnen lesen,
anlegen, bearbeiten, veröffentlichen, zurückziehen und löschen.
Sprachwechsel verwendet eigenständige Kampagnen, keinen automatischen Fallback.
Maximal 100 Kampagnen je Sprache und 50 Vorlagen verhindern unbeschränkte Listen.

Die optionale Root-Map `popups` in `config/cms.json` definiert ausschließlich
Vorlagen und deren editierbare Elemente. Die vorhandenen acht Elementtypen,
Container, Medienoptimierung und Validierungsregeln werden unverändert genutzt:

```json
"popups": {
  "notice": {
    "label": "Website-Hinweis", "order": 0,
    "elements": {
      "heading": { "type": "text", "label": "Überschrift", "order": 0, "required": true },
      "text": { "type": "text", "label": "Text", "order": 1, "multiline": true },
      "action": { "type": "link", "label": "Aktionslink", "order": 2 }
    }
  }
}
```

Vorlagen sind nach dem Anlegen einer Kampagne nicht austauschbar. Kampagnenname
(intern), Zielseiten, Beginn/Ende, Priorität und Verzögerung sind feste CMS-Felder,
keine Inhaltsdefinitionen. Keine Zielseite bedeutet websiteweit; sonst gelten
stabile Seiten-Keys, einschließlich der Blog-Beitragsunterseiten dieser Seite.
Eigenständige Unterseiten werden separat ausgewählt. Höhere Priorität gewinnt,
bei Gleichstand die aufsteigende stabile Kampagnen-ID. Es erscheint maximal ein Popup.

Der Editor gliedert sich in **Kampagne** (Name, Vorlage), **Inhalt** (Felder der Vorlage)
und **Ausspielung** (Zielseiten, Zeitraum, Verzögerung, Priorität). Zielseiten sind eine
ausdrückliche Wahl: „Alle Seiten“ (sendet `[]`) oder „Nur ausgewählte Seiten“ mit
Checkboxen; diese Variante ohne angekreuzte Seite wird lokal abgelehnt
(`campaign-targets.js`). Der Status erscheint als Chip (Neu, Aktiv, Geplant, Abgelaufen,
Deaktiviert) in Liste und Kopf; Speichern, Vorschau, Aktivieren/Deaktivieren und Löschen
liegen in einer am unteren Rand klebenden Aktionsleiste.

## Download im Popup

Ein Textfeld mit `"validation": {"format": "download"}` in einer Popup-Vorlage wird
im Popup zum Formular des gewählten Downloads oder der Newsletter-Anmeldung
(`public/assets/js/popups/download.js`), auf Wunsch mit festem
[Aufhänger](FUNNELS.md#aufhänger). Die Styles lädt das Script nach. Das Popup
verlinkt keine Datenschutzerklärung; der Hinweistext des Angebots steht im
Formular. Eigene Popup-Renderer müssen das Feld selbst behandeln.

## Veröffentlichung und Zeiträume

Speichern prüft Pflichtfelder und Medien und übernimmt Inhalt, Zielseiten,
Zeitraum, Priorität und Verzögerung sofort. Die Kampagne wird für den angegebenen
Zeitraum aktiviert; zukünftige Zeiträume bleiben bis zu ihrem Beginn unsichtbar.
„Deaktivieren“ beendet auch geplante Auslieferungen. „Aktivieren“ stellt die
Sichtbarkeit wieder her. Beide Aktionen sowie Löschen verlangen Bestätigung.
Die bestehenden `publish`-/`unpublish`-Endpunkte bleiben kompatibel.

Die Oberfläche zeigt UTC ausdrücklich an. Die API akzeptiert sekundengenaue
ISO-Zeitstempel mit Offset, normalisiert sie zu UTC und lehnt ungültige Daten ab.
Leerer Beginn: sofort; leeres Ende: unbegrenzt. Beginn ist einschließlich, Ende
ausschließlich. Ende muss nach Beginn liegen. Bereits abgelaufene Zeiträume
bleiben abgelaufen, auch nach dem Speichern. Zustände: Deaktiviert, Geplant,
Aktiv, Abgelaufen. Keine Cronjobs:
Die Datenbankabfrage prüft die Zeit bei jeder öffentlichen Auslieferung.

## Website-Anbindung

Der Website-Controller liefert bei konfigurierten Vorlagen `popupContext`.
Das Website-Template bindet den mitgelieferten, anpassbaren Baustein ein:

```php
<?php require \Vizyon\Core\ApplicationFactory::directory() . '/templates/website/popups.php'; ?>
```

Das zentrale Theme muss wie in `example` eingebunden sein. Die Beispielwebsite
enthält bereits die Einbindung und eine Vorlage, aber keine vorab veröffentlichte
Kampagne. Andere Frontends können `PublishedPopups::forPage()` per DI oder
`GET /api/v1/popups?pageKey=home&locale=de-DE` verwenden. Die öffentliche API
startet keine Sitzung, setzt keine Tracking-Cookies und antwortet immer mit
`Cache-Control: no-store`, auch bei leerer Auswahl. Entwürfe, Versions-Tokens und
interne Kampagnennamen sind niemals Teil ihrer Antwort. Ohne Vorlagen entfällt
die zusätzliche Popup-Datenbankabfrage.

Der Standardbaustein rendert nur sichere DOM-Elemente, kein editierbares HTML
oder JavaScript. Native Dialoge unterstützen Schließen/Escape und Fokusrückgabe.
Verzögerung: 0–60 Sekunden. Offene Dialoge anderer Funktionen werden nicht überlagert.
Ein abgelaufenes Popup wird geschlossen; Zeitprüfung nutzt die Serverzeit.
Es gibt keine dauerhafte Wiederholungssperre: Auslieferung erfolgt je Seitenaufruf.
Bereits geöffnete Seiten fragen später beginnende oder zurückgezogene Kampagnen
nicht fortlaufend ab; neue Auslieferungen verwenden den aktuellen Stand.
Kein Ersatz für eine eigenständige Consent-Verwaltung.

Entfernte oder strukturell geänderte Vorlagen werden nicht mehr öffentlich
ausgeliefert, bis sie wieder passen oder neu freigegeben sind. Gespeicherte Daten
werden nicht automatisch gelöscht. Medien bleiben erhalten, solange Entwurf
oder freigegebene Fassung sie benötigen; anschließend greift die referenzsichere
Bereinigung. Neue Dateien werden vor dem Datenbank-Commit vollständig optimiert.

## Installation und Tests

Vor Migration Datenbank sichern, dann im jeweiligen Website-Projekt:

```sh
composer migrate -- --no-interaction
composer assets
```

Migration `Version20261026090000` ergänzt `cms_popup_campaigns` und
`cms_popup_campaign_media`. API-Schreibzugriffe unter `/api/v1/admin/popups`
benötigen Anmeldung, CSRF, Version und Config-Hash. Statt Anmeldung und CSRF
genügt ein [API-Token](API-TOKENS.md) (`Authorization: Bearer …`, nur über HTTPS) eines Administrators. POST zum Basisendpunkt legt
an, POST `/{id}` speichert; POST `/{id}/publish`, `/unpublish`, `/delete` ändern
explizit den Status. Konflikte bieten bewusstes Neuladen statt Überschreiben.

Prüfung: `composer test:popups`, `composer test:popup-media`,
`composer test:popup-migration`, `npm test`. Die Browser-Fixture
`node tests/browser/popups-server.mjs` verwendet echte Templates und Module,
aber ausschließlich lokale Speicher-Mocks, keine Kundendaten.
