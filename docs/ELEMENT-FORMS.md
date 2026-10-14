# Config-basierte Eingabemasken für Abschnitte

## Umfang

Ein Abschnitt unter `#content/<page>/sections/<section>` zeigt jetzt Formulare
für alle acht Elementtypen. `label`, `help`, `order` und Eingaberegeln kommen
aus der Config; technische Feldnamen erscheinen nicht als Beschriftung.

**Aktuell ist dies eine lokale Formularvorschau.** Eingaben und ausgewählte
Dateien liegen ausschließlich im Arbeitsspeicher des Browser-Tabs. Es gibt
keinen Abschnitts-Speicherbutton, keinen Upload und keine Veröffentlichung.
Beim Verlassen geänderter Masken wird vor dem Verwerfen gewarnt. Neuladen,
Abmelden oder bestätigtes Verwerfen entfernt die lokalen Eingaben. Vorhandene
Titel-/SEO-Entwürfe und deren Speicherung bleiben davon getrennt.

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
| `container` | Rekursive Feldgruppe oder Liste mit stabilen lokalen Instanz-IDs |

Wiederholbare Container übernehmen `initialInstances`. Hinzufügen, Entfernen
und Sortieren werden nur entsprechend `allowAdd`, `allowDelete`, `sortable`
und `maxInstances` angeboten. Sortieren hat Tastaturbuttons, Löschen eine
Bestätigung. Einzellisten und Untercontainer gehören zur jeweiligen Instanz.
Leere Pflichtwerte sind für lokale Entwürfe erlaubt; `required` wird als
Veröffentlichungsanforderung erklärt. Mindestanzahlen werden noch nicht als
Veröffentlichungskontrolle geprüft.

## Validierung und Grenzen

Feldfehler erscheinen nach Verlassen des Felds und werden bei Korrektur
aktualisiert. Dateiformat, Größe und maximale Bildanzahl werden vor lokaler
Übernahme geprüft. Pixelgrößen, Videodauer, tatsächlicher Dateiinhalt und
optimierte Medien müssen später zusätzlich serverseitig validiert werden.
Browser-MIME-Typen sind keine Sicherheitsprüfung.

Der Server liefert geprüfte, rekursiv sortierte `sections[].definitions`.
Unbekannte Elementtypen/-optionen, widersprüchliche Grenzen und ungültige
Datumsregeln ergeben einen Config-Fehler. Maximal zwölf Containerebenen und
500 initiale Formularplätze verhindern unkontrollierte Aufblähung; weitere
lokale Instanzen unterliegen ebenfalls einem 500-Felder-Limit.
Dies ist keine vollständige Config-Aktivierung oder Inhaltsmigration.

## Architektur und nächster Schritt

`ElementDefinitions` prüft Definitionen im Model-Layer; `SectionView` liefert
sie über die vorhandenen authentifizierten Seitendetails. JavaScript trennt
Zustand/Validierung, native Felder, Medienauswahl und rekursive Gruppierung.
Moderatoren sehen deaktivierte Masken. Versteckte Buttons ersetzen später
keine serverseitige Autorisierung.

Vor dauerhafter Speicherung fehlen ein versioniertes Abschnittsmodell,
serverseitige Wert-/Instanzvalidierung und die transaktionale Medienanbindung:
zuerst optimieren, dann Inhalte übernehmen, danach nicht mehr referenzierte
Vorgänger löschen. Die vorhandene separate Upload-API wird bewusst nicht
verwendet, um keine unverknüpften Medien oder Originale zu hinterlassen.

Tests: `composer test:element-definitions` und
`node --test tests/element-forms.mjs`; Regressionen über `composer test:content`
und `node --test tests/*.mjs`.
