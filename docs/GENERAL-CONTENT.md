# Konfigurierte allgemeine Inhalte

## Definition und Bearbeitung

Zusätzliche Felder unter `general` in `config/cms.json` erscheinen unter
„Allgemein → Weitere Website-Inhalte“. Die Beispiel-Config enthält
`general.contact` mit Kontakt-E-Mail und Telefonnummer. Labels, Reihenfolge,
Hilfen, Typen und Validierungsregeln stammen ausschließlich aus der Config.

Unterstützt werden dieselben acht Typen wie in Abschnitten: Text, Zahl, Datum,
Bild, Video, Bilderserie, Link und rekursive Container. Wiederholbare Container
beachten `allowAdd`, `allowDelete`, `sortable` und Instanzgrenzen.
Pflichtfelder und Mindestanzahlen werden hier bereits beim Speichern geprüft,
weil allgemeine Werte sofort für die Website verfügbar sind, ohne separaten
Veröffentlichungsschritt. Die feste Website-Basis (Titel, Favicon, SEO,
Social-Profile und Darstellung) bleibt unabhängig davon bestehen.

Die Header-Inhaltssprache wählt einen eigenen Wertesatz. Es gibt keinen
automatischen Sprach-Fallback; noch nicht bearbeitete Sprachen zeigen leere
Werte. Ohne aktive Website-Sprache bleibt die Maske schreibgeschützt.
Nur aktive Administratoren dürfen diesen Verwaltungsbereich lesen und speichern.

## Speicherung und Schutz

`GET /api/v1/admin/general/content?locale=de-DE` liefert Definitionen,
`elements`, `media`, `locale`, `canEdit`, `values.version` und `schemaHash`.
GET erzeugt keine Datenbankzeilen. Fehlende Definitionen ergeben einen
verständlichen Leerzustand.

`POST` auf dieselbe URL akzeptiert JSON oder Multipart mit einem JSON-Feld
`payload` und Dateien `f0` bis `f19`. Das Payload enthält `version`, `schemaHash`
und `elements`; Sitzung und `X-CSRF-Token` sind erforderlich. Native Fetch-Aufrufe
zeigen Laden, Feldfehler mit verlinkter Zusammenfassung, Wiederholung,
Konflikt-Neuladen und Erfolg ohne Seitenreload.

Werte werden typisiert geprüft, Medien vollständig optimiert und erst danach
gemeinsam transaktional gespeichert. Originale bleiben nicht erhalten.
Ersetzte, nicht mehr referenzierte Medien werden vollständig entfernt;
Referenzen aus anderen Bereichen schützen weiterhin verwendete Dateien.
Versions-/Config-Konflikte ändern nichts am bisherigen Stand. Entfernte
Config-Schlüssel mit gespeicherten Daten erfordern eine Inhaltsmigration;
Speichern löscht sie nicht stillschweigend.

Ungespeicherte Eingaben werden bei Tab-, Sprachwechsel, Abmeldung und Verlassen
geschützt. Während des Speicherns ist Navigation gesperrt. Abmeldung entwertet
ausstehende Antworten und entfernt die Maske.

## Website-Anbindung

Der Website-Controller stellt `$generalContent` mit aktuell definierten Werten
und ihren Medien bereit. Zum Beispiel:

```php
$email = $generalContent['elements']['contact']['elements']['email'] ?? null;
```

Werte im Template immer passend escapen. Alternativ kann eine eigene Integration
`GeneralContentService::publicValues($locale)` per DI verwenden. Nicht mehr
definierte Felder/Medien werden im Website-Datensatz ausgeblendet.
Die Beispielwebsite verwendet gespeicherte Kontakte im Footer. Ohne Definitionen
erzeugt die Standard-Website-Anbindung keine zusätzliche Datenbankabfrage.

Migration `Version20261025090000` ergänzt `cms_general_content` und die
referenzsichere Medientabelle. Vor Migration sichern; danach Website-Assets
mit `composer assets` aktualisieren. Tests: `composer test:general-content`,
`composer test:general-content-migration`, `node --test tests/general-content-ui.mjs`.
