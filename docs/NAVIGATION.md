# CMS-Navigation und Bearbeitungsansichten

## Grundstruktur

Die CMS-Startseite bietet fünf Haupttabs. Inhalte werden über eine Hierarchie
von Listen und Detailseiten erreicht. PageNavigation bezeichnet den Wechsel
auf eine eigene Unterseite. Die Startseite ist unter `/` implementiert; ihre
fünf Hauptbereiche verwenden Hash-URLs (`/#general`, `/#pages`, `/#statistics`,
`/#users`, `/#settings`). Die native Fetch-API lädt Session und geschützte
Übersichtsdaten. Auch Wechsel zwischen CMS und Zugangsansichten erfolgen ohne
Dokument-Neuladen. Detailseiten und Inhaltsbearbeitung sind noch nicht implementiert.

```text
Startseite
├── Allgemein
├── Seiten
│   └── Seitendetail [PageNavigation]
│       ├── Titel und seitenspezifische SEO
│       ├── Sections [Tab]
│       │   └── Section-Detail [PageNavigation]
│       │       └── Editierbare Elemente aus der Konfiguration
│       └── Beiträge [Tab]
│           └── Beitragsdetail [PageNavigation]
│               ├── Editierbarer Texteditor
│               └── Kommentare dieses Beitrags
├── Statistik
├── Benutzer und Gruppen
└── Einstellungen
```

## Allgemein

Bearbeitbar sind Standardtitel der Website, allgemeine SEO-Tags, Kontaktdaten,
Öffnungszeiten und Farbschema. Eingabefelder und Validierung stammen aus
`general`. Die Darstellung gruppiert zusammengehörige Felder verständlich.
Das Website-Farbschema ist vorläufig vom festen Rot-Weiß-Theme des CMS getrennt.

## Seiten und Seitendetail

Unter **Seiten** werden zunächst alle konfigurierten Seiten aufgelistet.
Die Auswahl öffnet die zugehörige Unterseite. Dort lassen sich der Titel und
seitenspezifische SEO-Werte ändern; darunter befinden sich die Tabs **Sections**
und **Beiträge**. Die Seite bildet gleichzeitig das Thema ihrer Beiträge.

Das Hinzufügen oder Entfernen von Seiten und Section-Definitionen erfolgt
über die Konfiguration. Welche redaktionellen Aktionen zusätzlich verfügbar
sind, etwa neue Beiträge anlegen, wird später verfeinert.

## Sections und Section-Detail

Der Tab zeigt alle Sections der ausgewählten Seite in konfigurierter Reihenfolge.
Die Auswahl einer Section öffnet deren Unterseite. Sie zeigt sämtliche durch
`sections` freigegebenen Elemente mit passenden Eingaben, beispielsweise
Textfelder, Bildauswahl oder Video-Referenzen. Werte werden im Kontext dieser
Seite und Section gespeichert.

## Beiträge und Beitragsdetail

Der Tab zeigt alle Beiträge der ausgewählten Seite. Die Auswahl öffnet den
Beitrag in einem editierbaren Texteditor. Darunter werden dessen Kommentare
angezeigt. Redaktionelle Kommentaransichten können je nach Berechtigung auch
noch nicht freigegebene Kommentare enthalten; öffentliche Ansichten nicht.

Editorformat, Toolbar, Kommentaraktionen und Blog-Konfigurationsmodell sind
noch offen. Bei vielen Kommentaren wird die Liste paginiert oder schrittweise
geladen, ohne ihren Platz unter dem Editor zu verändern.

## Weitere Haupttabs

- **Statistik:** vorgesehene Kennzahlen; Umfang und Datenquellen bleiben offen.
- **Benutzer und Gruppen:** Identitäten, Gruppenzuordnungen und Zugriffsrechte.
- **Einstellungen:** vorgesehener Bereich; konkrete Funktionen bleiben offen.

Glossar und FAQ bleiben geplante Module, erhalten zunächst keinen zusätzlichen
Haupttab. Ihre Einordnung wird separat entschieden.

## Verhalten und Orientierung

Die folgenden Verhaltensregeln sind Vorschläge zur Umsetzung:

- Jede Unterseite zeigt einen verständlichen Titel und den Weg zurück zur
  übergeordneten Liste; Breadcrumbs bilden den Seitenkontext ab.
- Zurücknavigation erhält den aktiven Tab und vorhandene Listenfilter.
- Nicht gespeicherte Änderungen werden vor dem Verlassen angekündigt.
- PageNavigation bietet stabile URLs; Browser-Zurück und direkte Aufrufe
  müssen funktionieren. Bei dynamischen Wechseln wird der Fokus zur neuen
  Seitenüberschrift gesetzt.
- Aktive Hauptnavigation wird mit `aria-current` kenntlich gemacht. Echte
  In-Page-Tabs erhalten die passende Tab-Semantik und Tastaturbedienung.
- Lade-, Fehler-, Leer- und Erfolgszustände folgen [DESIGN.md](DESIGN.md).
  Leere Sections verweisen auf die Konfiguration; leere Beitragslisten bieten
  eine Anlegeaktion nur dann, wenn diese vorgesehen und erlaubt ist.

Alle Views prüfen Rechte; das Ausblenden eines Tabs ersetzt keine serverseitige
Berechtigungsprüfung.
