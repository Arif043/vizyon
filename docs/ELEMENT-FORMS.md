# Config-basierte Eingabemasken für Abschnitte

## Umfang

Ein Abschnitt unter `#content/<page>/sections/<section>` zeigt jetzt Formulare
für alle acht Elementtypen. `label`, `help`, `order` und Eingaberegeln kommen
aus der Config; technische Feldnamen erscheinen nicht als Beschriftung.

„Abschnitt speichern“ übernimmt Werte sprachabhängig direkt auf die Website.
Bis dahin bleiben Änderungen und ausgewählte Dateien im Browser. Beim Verlassen
wird vor dem Verwerfen gewarnt; während des Speicherns ist Navigation gesperrt.
Dateiauswahl allein ändert die Website nicht. Titel, SEO und Abschnitte teilen
den Versionszähler der Seite und Sprache. Ein Abschnittsschreibzugriff verändert
keine Titel-/SEO-Werte und keine anderen Abschnitte.

## Masken

| Element | Darstellung |
| --- | --- |
| `text` | Textfeld, mehrzeiliges Feld oder native Auswahl bei `allowedValues` |
| `number` | Zahlenfeld mit Ganzzahl-/Dezimalmodus und Grenzen |
| `date` | Natives Datumsfeld mit frühestem/spätestem Datum |
| `link` | Adresse und Link-Beschriftung, inklusive relativer Pfade |
| `image` | Dateiauswahl und Alternativtext, außer bei dekorativen Bildern |
| `video` | Dateiauswahl für MP4, MOV und WebM |
| `image_series` | Mehrfachauswahl, Alternativtexte und sortierbare Bildliste |
| `container` | Rekursive Feldgruppe oder Liste mit stabilen gespeicherten Instanz-IDs |

Wiederholbare Container übernehmen `initialInstances`. Hinzufügen, Entfernen
und Sortieren werden nur entsprechend `allowAdd`, `allowDelete`, `sortable`
und `maxInstances` angeboten. Sortieren hat Tastaturbuttons, Löschen eine
Bestätigung. Einzellisten und Untercontainer gehören zur jeweiligen Instanz.
Pflichtfelder und Mindestanzahlen werden beim Speichern des gewählten Bereichs
geprüft. Noch nicht bearbeitete Abschnitte blockieren dessen Speicherung nicht.
Bildfelder und Bilderserien zeigen kleine Vorschauen für vorhandene und neue
Dateien; statt des leeren nativen Dateinamens erscheint eine beschriftete Aktion.

## Validierung und Grenzen

Feldfehler erscheinen nach Verlassen des Felds und werden bei Korrektur
aktualisiert. Fehler des Servers erscheinen zusätzlich in einer fokussierten
Zusammenfassung mit Links zu den jeweiligen Feldern. Eingaben und Dateiauswahl
bleiben bei Fehlern erhalten. Versions-/Config-Konflikte bieten bewusstes
Neuladen statt automatisches Überschreiben.

Alle Werte und Instanzaktionen werden serverseitig geprüft. Dateien werden
anhand tatsächlichen Inhalts validiert; Größen, Pixelmaße und gegebenenfalls
Videodauer beziehen sich auf das optimierte Ergebnis. Bilder werden WebP,
Videos H.264/AAC-MP4. Vor der Inhaltsübernahme sind Originale entfernt.
Pro Speichervorgang maximal 20 Dateien, insgesamt 100 MB und ein neues Video.
Ein Bild darf vor Verarbeitung höchstens 20 MB und 16 Megapixel haben.

Der Server liefert geprüfte, rekursiv sortierte `sections[].definitions`.
Unbekannte Elementtypen/-optionen, widersprüchliche Grenzen und ungültige
Datumsregeln ergeben einen Config-Fehler. Maximal zwölf Containerebenen und
500 Formularplätze verhindern unkontrollierte Aufblähung; Felder, Instanzen und
Bilderserien-Einträge werden auch serverseitig begrenzt. JSON-Metadaten sind auf
1 MiB begrenzt.
Dies ist keine vollständige Config-Aktivierung oder Inhaltsmigration.

## Speicherung und Medienlebenszyklus

`ElementDefinitions` prüft Definitionen im Model-Layer; `SectionView` liefert
sie über die vorhandenen authentifizierten Seitendetails. JavaScript trennt
Zustand/Validierung, native Felder, Medienauswahl und rekursive Gruppierung.
Seitenabschnitte und allgemeine Elemente sind ausschließlich Administratoren
zugänglich. Redakteure verwenden dieselben Masken nur für Beitragsfelder;
Moderatoren haben keinen Elementeditor. Schreibzugriffe benötigen CSRF.

`POST /api/v1/admin/content/{page}/sections/{section}?locale=de-DE` akzeptiert
Multipart mit `payload` (JSON: `version`, `schemaHash`, `elements`) und bis zu
20 Dateien `f0`–`f19`. Medienwerte enthalten entweder `mediaId` eines bereits
im Abschnitt referenzierten Mediums oder einen `upload`-Token. Beliebige IDs
aus anderen Inhalten können nicht angehängt werden. Die Antwort sind aktuelle
Seitendetails mit typisierten `sections[].values` und fertigen Medien-URLs.

Neue Dateien werden ohne DB-Schreibzugriff vorbereitet. Unter derselben
Installationssperre wie Metadaten werden danach Rechte, Sprache, Version und
Config erneut geprüft und Abschnitt plus Medienreferenzen atomar gespeichert.
Fehler verwerfen die vorbereiteten Dateien. `PageDraft.sections` enthält Werte;
die Doctrine-Many-to-Many-Tabelle `cms_page_draft_media` schützt gemeinsam
referenzierte Medien. Erst nach Commit werden nicht mehr referenzierte Vorgänger
vollständig entfernt; fehlgeschlagene Löschungen bleiben als wiederholbare Jobs.
GET erzeugt keine Datensätze: Startinstanz-IDs werden deterministisch abgeleitet.
Entfernte Definitionen mit gespeicherten Werten erfordern eine bewusste Migration.

Vor Einrichtung Datenbank sichern und `composer migrate -- --no-interaction`
ausführen. Die additive Migration übernimmt String-Kollationen der bestehenden
Tabellen für Fremdschlüssel und ist nach teilweisem DDL erneut ausführbar.
`FFMPEG_BINARY` und `FFPROBE_BINARY` müssen auf ausführbare lokale Programme zeigen.
Videos werden für diesen atomaren Ablauf direkt verarbeitet, nicht erst nach
der Inhaltsübernahme vom Worker. Webserver-Zeitlimits müssen lange Uploads und
Verarbeitung zulassen; der Browser wartet maximal fünf Minuten.

Sortierbare Container und Bilderserien verwenden Pfeilbuttons mit Tooltips und
zugänglichen Namen. Auf Geräten mit Maus lassen sich Einträge am separaten
Ziehgriff verschieben; eine Einfügemarkierung zeigt davor/danach. Verschachtelte
Listen bleiben getrennt, und Konfigurationen ohne `sortable` erhalten keinen Griff.
Pfeiltasten am Griff und die Pfeilbuttons funktionieren ohne Ziehen. Reihenfolge,
IDs, Feldwerte und ausgewählte Dateien bleiben im lokalen Entwurf erhalten;
erst Speichern übernimmt Änderungen. Während Speichervorgängen und ohne
Schreibrechte ist auch Drag-and-drop gesperrt.

Tests: `composer test:sections`, `composer test:section-migration`,
`composer test:element-definitions` und `node --test tests/*.mjs`.
`tests/element-sorting.mjs` prüft Einfügepositionen, Tastatur/Fokus,
verschachtelte Listen, Nur-Lesen-/Speichersperren und erhaltene Eingaben.
