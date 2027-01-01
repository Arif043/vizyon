# Deklarative CMS-Konfiguration – Vertrag v1

## Zweck und Stand

Die Config definiert editierbare Inhalte, Labels und Regeln; das CMS erzeugt
Eingabemasken, das Frontend bestimmt das HTML. Definitionen liegen in der
versionierten Datei, Werte in der Datenbank.
Standardtitel, Favicon, allgemeines SEO sowie Social-Media-Profile und Sprache/
Darstellung sind feste CMS-Funktionen außerhalb der Config; ihre Werte sind editierbar.

Dieses Dokument legt das Ziel-Format v1 fest. Ein erster Seitenkatalog mit
Titel-/SEO-Textentwürfen ist implementiert, siehe [CONTENT.md](CONTENT.md).
Für Abschnittselemente existiert eine rekursive Definitionsprüfung mit
Eingabemasken für alle acht Typen; siehe [ELEMENT-FORMS.md](ELEMENT-FORMS.md).
Abschnittswerte, Instanzaktionen und Medien werden serverseitig validiert und
als sprachabhängige Entwürfe gespeichert. Config-Aktivierung und Veröffentlichung fehlen noch.
Die allgemeine SEO-Maske und ihre API bleiben unabhängig von
der Config bestehen; siehe [GENERAL-SEO.md](GENERAL-SEO.md).

Format: JSON. Der Seitenkatalog liest `config/cms.json`; Beispiele unter
`docs/examples/` werden nicht automatisch geladen. Das [JSON Schema](schema/cms-config.schema.json)
prüft Definitionen, ersetzt aber keine Semantik- oder Wertvalidierung.

## Bereiche und Hierarchie

| Schlüssel | Inhalt |
| --- | --- |
| `schemaVersion` | Muss für diesen Vertrag `1` sein |
| `revision` | Eindeutige Revisionskennung; Aktivierung erfasst außerdem einen Hash |
| `general` | Map websiteweiter Elementdefinitionen, meist Container |
| `content` | Map der konfigurierten Seiten |
| `popups` | Optionale Map von Popup-Vorlagen (`label`, `order`, `elements`); Kampagnen werden im CMS verwaltet |
| `appointments` | Optional `{ "enabled": true }` schaltet den Bereich Termine frei; fehlt der Block, ist er aus. Siehe [APPOINTMENTS.md](APPOINTMENTS.md) |

Keine weiteren Root-Schlüssel; `pages`/`sections` sind keine Root-Bereiche.
Popup-Vorlagen verwenden die vorhandenen Elementtypen; Zielseiten und
Veröffentlichungszeiträume gehören zum eigenen Kampagnenmodell, siehe [POPUPS.md](POPUPS.md).
Leere Maps sind erlaubt. Technische Schlüssel folgen
`^[a-z][a-z0-9_]*$` und bleiben stabil; Labels dürfen sich ändern.
Schlüssel sind höchstens 80 Zeichen, Labels 1–200 Zeichen und nicht nur Leerraum.
Reserviert unter `general`: `default_title`, `favicon`, `seo`, `social_profiles`
und `presentation`; siehe [feste globale Vorgaben](GENERAL-PREFERENCES.md).

```text
content.<pageKey>
├── label, order, path oder paths
├── title                  optionale Textdefinition für einen Seitentitel
├── seo                    optionaler Einzelcontainer
├── blog                   optionales Blog-Thema für diese Seite
└── sections.<sectionKey>
    ├── label, order
    └── elements.<elementKey>
        └── elements.<childKey> … bei Containern
```

Seiten benötigen `label`, `order`, `sections` und `path` oder `paths`. `path` ist ein
je Sprache eindeutiger Website-Pfad wie `/` oder `/leistungen`, kein Dateipfad/CMS-Link.
Das Frontend muss die Pfade unterstützen; die Config erzeugt keine Frontend-Routen.
Seiten/Abschnitte werden nur über Config-Änderungen angelegt; reservierte Pfade siehe [WEBSITE-ROUTING.md](WEBSITE-ROUTING.md).
`paths` ordnet Sprachen präfixfreie Pfade zu und hat Vorrang vor `path`; siehe [MULTILINGUAL.md](MULTILINGUAL.md).

`title` verwendet `text`; ohne Definition ist kein Seitentitel editierbar. Ohne nichtleeren Wert gilt der feste Standardtitel.
`seo` verwendet `container` ohne Wiederholung. Felder legt die Config fest;
die Zuordnung zu erlaubten Head-Tags übernimmt der Frontend-Adapter.
`blog` enthält `topic` (stabiler Schlüssel), optional `label` (Standard „Blog“).
Kommentare werden ausschließlich pro Beitrag im CMS eingestellt: deaktiviert,
mit Freigabe oder direkt veröffentlichen. Der alte Config-Schlüssel
`commentsEnabled` wird ignoriert. Details: [COMMENTS.md](COMMENTS.md).
Optional definiert `blog.elements` zusätzliche Eingaben pro Beitrag mit denselben
Elementdefinitionen wie ein Abschnitt. Ausschließlich der Quill-Inhalt ist fest
eingebaut; Titel, Kurzbeschreibung, Bild usw. entstehen nur durch die Config.
Der Blog erscheint als eigener Bereich unterhalb von „Abschnitte“, nicht in der
Abschnittsliste. Ohne `blog` ist er deaktiviert.
Das ältere `posts: {"enabled": true}` bleibt als Kurzform mit Seiten-Key als Thema
unterstützt. Beiträge gehören eindeutig zu Seite, Thema und Sprache; dasselbe
Thema auf zwei Seiten teilt keine Beiträge. Auch Unterseiten wie `/wissen/pflege`
können einen Blog definieren. Sie sind normale Seiten mit eigenem Config-Key.
Blog und normale Abschnitte besitzen unabhängige Navigation und Zählung.
Details: [BLOG.md](BLOG.md).

## Elemente und Werttypen

Jedes Element benötigt `type`, `label`, `order`. `order` ist eine nichtnegative
Ganzzahl, innerhalb jeder Element-/Seiten-/Abschnittsmap eindeutig. JSON-
Objektreihenfolge ist nicht der Sortiervertrag. Gemeinsame optionale Schlüssel:
`help` als Erklärung und `required` (Standard `false`). Pflichtwerte müssen bei
Veröffentlichung vorliegen. Entwürfe dürfen fehlen, aber nicht typwidrig sein.

Es gibt genau acht Typen. `textarea`, `richtext`, `boolean`, `select`, `seo`,
`contact` und `opening_hours` sind keine zusätzlichen Elementtypen.
Mehrzeiliger Text ist `text` mit `multiline: true`; Auswahlfelder verwenden
`text.validation.allowedValues`. Komplexe Inhalte bestehen aus Containern.
Mit `"format": "download"` wählt der Editor eine Datei aus „Downloads“ aus einer Liste;
gespeichert wird ihre ID (32 Zeichen), ein Template übergibt sie als `$downloadOffer` an den
Download-Baustein ([DOWNLOADS.md](DOWNLOADS.md#download-in-beitragen-und-abschnitten)).

| Typ | Gespeicherter Wert | Validierung |
| --- | --- | --- |
| `text` | String | Unicode-Länge, allowedValues, Format plain/email/phone/color/download |
| `number` | JSON-Zahl | Endlich; optional minimum/maximum, integer |
| `date` | `YYYY-MM-DD` | Gültiges Kalenderdatum; minimum/maximum, keine Uhrzeit |
| `image` | `{mediaId, alt}` | Berechtigtes, fertiges Bild; Alt-Text |
| `video` | `{mediaId}` | Berechtigtes, fertig optimiertes Video |
| `image_series` | Geordnete Liste `{id, mediaId, alt}` | Bilder, eindeutige Eintrags-IDs, minItems/maxItems |
| `link` | `{url, label}` | Textlabel; erlaubte URL-Schemata und interne Pfade |
| `container` | Einzelinstanz oder geordnete Instanzliste | Rekursive Prüfung, IDs, Anzahl und Aktionen |

### Desktop- und Mobile-Medien

Bild- und Videoelemente bieten unabhängig von der Config eine Desktop-Datei und
eine optionale Mobile-Datei. Das gilt auch für einzelne Bilder einer Bilderserie
und für Medien in Containern, allgemeinen Inhalten, Beiträgen und Popups.
Die bestehenden `mediaId`-/`alt`-Felder bleiben die Desktop- und Standardvariante;
eine Mobile-Variante ergänzt `mobile`. Bestehende Werte funktionieren unverändert:

```json
{
  "mediaId": "desktop-media-id",
  "alt": "Garten im Sommer",
  "mobile": { "mediaId": "mobile-media-id", "alt": "Garten im Sommer" }
}
```

Bei Videos entfallen die Alt-Texte. In Upload-Anfragen ersetzt `upload: "f0"`
jeweils die `mediaId`; Desktop und Mobile benötigen eigene Upload-Tokens.
Ohne Mobile-Datei verwendet das Frontend die Desktop-Datei. Mobile ohne Desktop
ist ungültig. Mit `mobile: null` beziehungsweise ohne `mobile` wird die Mobile-
Zuordnung entfernt. Beide Varianten werden vor der gemeinsamen Speicherung
optimiert und nach denselben Regeln validiert. Maximal zwei neue Videos und
insgesamt 100 MB Uploads sind pro Speichervorgang erlaubt.

Die CMS-Lese-API liefert beide Referenzen sowie deren Metadaten in `media`.
Die Website entscheidet über den Breakpoint. Für einen Wechsel unter 48rem
verwende bei Bildern `<picture><source media="(width < 48rem)" …>` und bei
Videos einen entsprechenden `<source>` vor der Desktop-Quelle. Ein Bild verwendet
den Desktop-Alt-Text als gemeinsame Beschreibung; beide Varianten sollten
denselben Inhalt zeigen. Bei Videos wird die Quelle beim Laden ausgewählt.

Fehlende optionale Werte werden als `null` geliefert; leere Bilderserien und
wiederholbare Container als `[]`. Einzelcontainer sind immer Objekte mit `id`
und `elements`. Pflichttext, Linklabel und Alt-Text sind nach Trimmen nicht leer;
`0` ist eine gültige Pflichtzahl. Bild-Alt-Text ist standardmäßig erforderlich;
`decorative: true` erlaubt und verlangt stattdessen `alt: ""`.

`validation` erlaubt nur die typspezifischen Schlüssel des JSON Schemas.
Ohne Regeln gelten Plattformgrenzen: Text/Linklabel/Alt bis 10.000 Zeichen,
URLs bis 2048 Zeichen, Listen bis 100 Einträge, maximal 12 Containerebenen.
Für konfigurierte Textfelder dürfen `validation.minLength` und
`validation.maxLength` bis 500.000 Unicode-Zeichen betragen. Kleinere Limits
bleiben verbindlich; ohne `maxLength` gilt weiterhin 10.000. Beispielsweise:
`"validation": { "maxLength": 500000 }` zusammen mit `"multiline": true`.
Seitenmetadaten, Abschnitte, allgemeine Inhalte, Popup-Kampagnen und zusätzliche Blog-Elemente
sind pro Speichervorgang weiterhin auf 8 MiB JSON-Daten begrenzt, einschließlich
JSON-Escaping. Das reicht auch für ein Feld mit 500.000 Emojis. Webserver-/PHP-
Anfragelimits müssen entsprechend groß sein. Der feste Blog-Editor behält sein
eigenes Limit von 100.000 Zeichen; URLs, Linklabels und Alt-Texte bleiben unverändert.
Bei MariaDB/MySQL für große Textfelder `max_allowed_packet` auf mindestens
64 MiB (`67108864`) konfigurieren. Öffentliche Snapshots und SQL-/JSON-Escaping
können das Datenbankpaket gegenüber dem eingereichten Text mehrfach vergrößern.
Diese Servereinstellung wird vom CMS nicht automatisch geändert.
Mediengrenzen aus [GENERAL-MEDIA.md](GENERAL-MEDIA.md) bleiben verbindlich;
Config-Grenzen für Medien dürfen nur strenger sein.

Medienregeln maxBytes/maxWidth/maxHeight/maxDuration beziehen sich auf das
fertige referenzierte Medium (Bytes, Pixel, Sekunden). Uploadgrenzen der
Plattform gelten zusätzlich vor Optimierung. Jede Bilderserien-Datei unterliegt
denselben Bild-/Alt-Regeln; minItems/maxItems begrenzen die Sammlung.

Textformate: `plain` ist Klartext, nicht HTML; `email` ist syntaktisch gültig;
`phone` erlaubt optionale führende + sowie Ziffern, Leerzeichen, (), - und /,
mit mindestens einer Ziffer; `color` ist `#RRGGBB`. Text verbietet Steuerzeichen
außer Zeilenumbrüchen/Tabulatoren bei `multiline: true`. Regeln gelten serverseitig.
Links erlauben standardmäßig https/http/mailto/tel und interne Pfade ab `/`;
`//host`, javascript/data, Steuerzeichen und Pfad-Traversal werden abgewiesen.
Eigene URL-Schemata sind nicht zulässig.

## Container und Instanzaktionen

| Option | Standard | Bedeutung |
| --- | --- | --- |
| `elements` | Pflichtmap | Elemente und weitere Untercontainer |
| `repeatable` | `false` | Einzelinstanz oder Liste |
| `instanceLabel` | Containerlabel | Singularbezeichnung, z. B. „Leistung“ |
| `allowAdd` | `false` | Weitere Instanzen im CMS anlegen |
| `allowDelete` | `false` | Instanzen im CMS entfernen |
| `sortable` | `false` | Instanzen im CMS umsortieren |
| `initialInstances` | `[]` | Geordnete, eindeutige Config-Schlüssel vorgegebener Instanzen |
| `minInstances` | `0` bei Wiederholung | Mindestanzahl für Veröffentlichung |
| `maxInstances` | `100` bei Wiederholung | Höchstanzahl, auch bei Entwürfen |

Einzelcontainer haben genau eine Instanz. Hinzufügen, Löschen und Sortieren
sind dort verboten; explizite Anzahlgrenzen müssen `1` sein und
`initialInstances` leer. Alle Aktionen benötigen zusätzlich Benutzerrechte.
`allowAdd: true` erteilt keine Berechtigung von sich aus.

Bei Wiederholung legt `initialInstances` die anfängliche Reihenfolge fest.
Der Server erzeugt stabile IDs und merkt sich die Zuordnung zum Config-Schlüssel;
die Datei enthält keine Datenbank-IDs oder Inhaltswerte. Ohne Sortierfreigabe
werden neue Instanzen angehängt; verbleibende Instanzen behalten ihre Reihenfolge.
Mit Sortierfreigabe bleibt die redaktionelle Reihenfolge bei Config-Aktivierung
erhalten. Änderungen an Vorgaben benötigen einen Migrationsplan; vorhandene IDs
und Werte bleiben erhalten. Entfernen einer Definition löscht nicht automatisch.
Bereits initialisierte und redaktionell gelöschte Vorgaben werden bei erneutem
Laden derselben Config nicht automatisch wieder angelegt.

Mit `allowAdd: false` und `allowDelete: false` ist der Bestand fest; `sortable`
darf trotzdem `true` sein. minInstances ≤ maxInstances; Startinstanzen dürfen
maxInstances nicht überschreiten. Ohne Anlegefreigabe müssen sie auch die
Mindestanzahl erfüllen. `required: true` verlangt bei Wiederholung
mindestens eine Instanz, bei Bilderserien mindestens ein Bild. Untercontainer
gehören zur konkreten Elterninstanz; Definitionen teilen keine Inhaltswerte.
Die wirksame Mindestanzahl ist somit max(minInstances/minItems, required ? 1 : 0).
Unmögliche Regeln, etwa required + maxItems 0, werden bereits in der Config abgewiesen.

## Adressierung

```text
general.contact.elements.phone
content.home.sections.hero.elements.headline
content.services.sections.offer.elements.services
content.services.sections.offer.elements.services.elements.details.elements.notice
```

Pfade adressieren Inhaltsstellen bzw. Definitionen, keine CSS-Selektoren.
Ein konkreter Wert wird über Definitionspfad und geordnete Kette seiner
Elterninstanz-IDs angesprochen. Listenindex und Label sind keine Identität.
Umsortieren ändert weder ID noch Zuordnung zu Medien oder Untercontainern.
Siehe [Config-Beispiel](examples/greenpanorama.cms.json) und
[getrennte Inhaltswerte](examples/greenpanorama.values.json).

## SEO, Medien und Systemdaten

Allgemeines SEO ist eine feste CMS-Funktion; nur seitenspezifisches SEO wird
als Container konfiguriert. Der Frontend-Adapter muss erlaubte
Tags kennen, escapen und pro name/property eindeutig zusammenführen. Vorschlag:
`null`/Leertext eines Seitenfeldes übernimmt den allgemeinen Wert; nichtleerer
Seitenwert überschreibt ihn. Explizite Tag-Unterdrückung bleibt offen.
Canonical-/Seiten-URLs werden nicht websiteweit unverändert vererbt.

Medien müssen vor Inhaltsübernahme optimiert und `ready` sein. Originale werden
nicht archiviert. Alte Medien werden nach Commit gelöscht, wenn keine aktive
oder aufbewahrte Inhaltsfassung sie mehr referenziert. Die Referenzprüfung muss
vor Einführung dynamischer Inhalte erweitert werden; Bereinigung bleibt wiederholbar.

Benutzer/Gruppen, Rechte, Statistik, IDs, Versionen, Status und Zeitstempel sind
Systemdaten, keine konfigurierbaren Elemente. FAQ/Glossar lassen sich als
wiederholbare Container ausdrücken; Suche und Sonderregeln wären zusätzliche
Dienste. Das CMS bleibt Rot/Weiß; Website-Farben sind Config-Werte.

## Prüfung und Aktivierung

1. JSON-Syntax und Schema prüfen; unbekannte Typen/Schlüssel ablehnen.
2. Semantik prüfen: eindeutige Pfade/Sortierwerte, gültige Grenzen/Datumswerte,
   Containerregeln, gültige Blog-Themen, Tiefenlimit.
3. Auswirkungen auf gespeicherte und veröffentlichte Fassungen analysieren.
4. Inkompatible Änderungen explizit migrieren; kein stilles Löschen/Umdeuten.
5. Revision und Hash unter Schreibsperre aktivieren; Fehler lassen die alte aktiv.
6. Formulare, Validator und API verwenden dieselbe aktive Definition.

Der Schema-Vertrag prüft Definitionen, nicht Wert-Payloads; diese stehen in
[API.md](API.md). Nächster Umsetzungsschritt: Loader + semantischer Validator,
dann rekursive Wertvalidierung/Persistenz, danach generierte Eingabemasken.
Keine Geheimnisse, ausführbaren Ausdrücke, Template-Pfade oder entfernten
Schema-Imports. Größen-/Tiefenlimits gelten bereits beim Laden. Beispiele
überschreiben weder Standardtitel/Favicon/allgemeines SEO noch bestehende APIs.

Die [Schema-Prüfung](examples/README.md) ersetzt keine Semantikprüfung und aktiviert nichts.

## Zahlungen (Verkaufs-Funnel)

| Variable | Bedeutung |
| --- | --- |
| `STRIPE_SECRET_KEY` | Geheimer Schlüssel von Stripe. Leer: keine Zahlungen; nur mit `APP_ENV=development` ersetzt eine Testseite den Anbieter. |
| `STRIPE_WEBHOOK_SECRET` | Signaturschlüssel des Webhook-Endpunkts `/api/v1/payments/webhook`. |

Einrichtung und Grenzen: [SALES.md](SALES.md).
