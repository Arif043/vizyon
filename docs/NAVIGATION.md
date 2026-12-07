# CMS-Navigation und Bearbeitung

## Status und Hauptbereiche

Die CMS-Startseite unter `/admin` hat die Bereiche Allgemein, Inhalt, Blogs, Popups,
Termine, Statistik, Benutzer und Gruppen in der Seitenleiste (mobil: Menü-Button mit
Schublade). „Termine“ erscheint nur, wenn `cms.json` das Modul freischaltet und das
Konto `manageAppointments` hat ([APPOINTMENTS.md](APPOINTMENTS.md)); `#appointments`
öffnet die Buchungen, die übrigen Tabs liegen unter `#appointments/plan`,
`#appointments/types` und `#appointments/settings`. Die
Ansicht Woche oder Monat ist ein Zustand des Buchungen-Tabs, keine eigene Adresse.
Inhalt, Popups und Benutzer sind Liste/Detail-Ansichten; ab 80rem bleibt die Liste
neben dem Detail sichtbar. Implementierte Hash-URLs:
`/admin#general`, `/admin#content`, `/admin#popups`, `/admin#appointments`, `/admin#statistics`, `/admin#users`.
`#pages` bleibt ein kompatibler Alias. Seitendetails liegen unter `#content/<pageKey>`.
Abschnitte öffnen `#content/<pageKey>/sections/<sectionKey>` mit Breadcrumb
zur Seite und zur Übersicht. Die Ansicht zeigt zunächst die konfigurierten
Elemente mit den zugehörigen Bearbeitungsmasken.
Native Fetch-Aufrufe und Navigation vermeiden Dokument-Neuladen.
Beim Wechsel in „Inhalt“, „Popups“, „Downloads“, „Termine“, „Statistik“ oder
„Benutzer und Gruppen“ bleibt der vorherige Bereich stehen, bis die neue Ansicht
fertig ist (höchstens 300 ms, `loading-notice.js`); danach erscheint sie mit
ihrem Ladehinweis. Ladehinweise erscheinen nur bei Ladezeiten über 300 ms,
Speichern zeigt sie sofort. Die Statistik behält beim Aktualisieren die
bisherigen Werte sichtbar.
Standardtitel/Favicon, allgemeines SEO, Social-Media-Profile, Sprache/Darstellung
und Benutzerverwaltung sind implementiert. „Inhalt“ bietet Seitenübersicht,
Suche, konfigurierte Titel-/SEO-Textentwürfe und Abschnittsübersicht, siehe
[CONTENT.md](CONTENT.md). Element-/Container-Masken, Beitragseditor und
Kommentarverwaltung sind implementiert. Seiten lassen sich in ihrer
Detailansicht ausdrücklich veröffentlichen oder zurückziehen.

```text
Allgemein
├── Standardtitel, Favicon und allgemeines SEO – fest eingebaut
├── Social-Media-Profile – fest eingebaut
├── Sprache und Darstellung – fest eingebaut
└── general-Elemente und Container – aus der Config
Inhalt
└── Seitendetail [PageNavigation]
    ├── Konfigurierter Seitentitel und seitenspezifisches SEO
    ├── Abschnitte [Tab]
    │   └── Abschnitt [PageNavigation]
    │       └── Elemente und Container
    │           └── Instanz → Untercontainer → weitere Elemente
    └── Blog [eigener Bereich, wenn konfiguriert]
        └── Beitragsliste
            ├── Beitrag → Texteditor
            └── Kommentare [Link rechts] → Kommentarverwaltung
```

## Allgemein

Die feste Website-Basis enthält Standardtitel, Favicon, allgemeines SEO sowie
Social-Media-Profile und Sprache/Darstellung. Die beiden neuen Bereiche sind in
[GENERAL-PREFERENCES.md](GENERAL-PREFERENCES.md) beschrieben. Weitere
Eingaben stammen aus `general`, einschließlich Labels und Hilfetexten.
Kontaktdaten, Öffnungszeiten und Website-Farben sind mögliche Definitionen,
keine automatisch vorhandenen Formulare. Das CMS selbst bleibt Rot/Weiß.

Der allgemeine SEO-Dialog bleibt dauerhaft eine feste CMS-Funktion, unabhängig
vom Interpreter. Vorhandene SEO-Werte und die zugehörige API bleiben bestehen.

## Seiten, SEO und Abschnitte

Die Seitenliste stammt aus `content` und folgt `order`. Seitendetails zeigen
einen editierbaren Titel nur bei vorhandener `title`-Definition. Sonst gilt
der feste Website-Standardtitel. Ein `seo`-Container definiert die SEO-Eingaben;
ohne ihn gibt es keine zusätzliche Seitenseo-Maske.

„Abschnitte“ zeigt `content.<pageKey>.sections`, ebenfalls nach `order`.
Ein Abschnitt öffnet aktuell eine Elementübersicht; die aus `elements`
generierte Bearbeitungsmaske bleibt Zielverhalten. Es gibt keine globale
Section-Liste mit implizit geteilten Werten. Seiten-/Abschnittsdefinitionen
werden nicht im CMS angelegt oder umgebaut, sondern in der Config.

## Container und Instanzen

Ein Einzelcontainer gruppiert seine Felder bzw. öffnet eine Detailansicht.
Ein wiederholbarer Container zeigt eine Instanzliste. Titel und Labels stammen
aus der Definition; Orientierung kann durch vorhandene Textwerte ergänzt werden.
Instanzen, nicht ihre Definitionen, werden redaktionell bearbeitet.

- „Hinzufügen“ nur bei repeatable + allowAdd, freiem Platz und Benutzerrecht.
- „Entfernen“ nur bei allowDelete und Benutzerrecht; Mindestanzahl wird vor
  Veröffentlichung geprüft, Unterinstanzen sind Teil der Bestätigung.
- Umsortieren nur bei sortable und Benutzerrecht; Drag-and-drop braucht eine
  Tastaturalternative, etwa „Nach oben“/„Nach unten“.
- Ohne Sortierfreigabe ist die Reihenfolge vorgegeben; Ergänzungen kommen ans Ende.
- Untercontainer öffnen die Felder der gewählten Elterninstanz, nicht die einer
  anderen Leistung oder Seite. IDs bleiben beim Verschieben unverändert.

Beispiel: Leistungen → Leistungsübersicht → Leistungen → Baumpflege → Weitere
Angaben → Stichpunkte. Breadcrumbs und Zurückaktionen erhalten den gesamten
Instanzkontext. Bilderserien verwenden eine geordnete Bildliste mit stabilen
Eintrags-IDs, ohne dafür einen neunten Elementtyp einzuführen.

## Beiträge und Kommentare

Eine `blog`-Definition zeigt den Blog-Bereich unterhalb von „Abschnitte“. Die
Beitragsliste ist auf Seite, Thema und Inhaltssprache begrenzt. Der Beitragstitel
öffnet den Quill-Editor; „Kommentare“ rechts öffnet eine separate Moderationsansicht
unter `#content/<pageKey>/blog/posts/<postId>/comments`. Beide verwenden Ajax und
eigene Zurücklinks. Im Editor werden keine Kommentare geladen. Alle CMS-Gruppen
dürfen moderieren; deaktivierte Kommentare bleiben dort mit Hinweis verwaltbar.
Für Moderatoren führt auch der Beitragstitel direkt zur Kommentarmoderation;
Beitragseditor und Einstellungen zur Kommentarannahme sind nicht verfügbar.
Siehe [BLOG.md](BLOG.md) und [COMMENTS.md](COMMENTS.md).

## Orientierung und Zustände

Erkennt ein Dashboard-Aufruf eine abgelaufene oder widerrufene Sitzung, öffnet
sich direkt die Anmeldeseite statt einer Gast-/Fehler-Zwischenseite. Alle Bereiche
nutzen denselben Ablauf; eine Sitzungsaktualisierung ohne Nutzer löst ihn ebenfalls
aus. Das CMS löscht lokale sensible Werte und blockiert verspätete Antworten und
weitere API-Aufrufe der alten Ansicht. Ungespeicherte Änderungen verhindern diese
Weiterleitung nicht. Normale Navigation schützt sie weiterhin. HTTP-403 wegen
fehlender Rechte sowie Offline-/Serverfehler behalten ihren bisherigen Fehlerzustand.
Die Erstinstallation führt nach wie vor zur Registrierung. Es gibt keine
Hintergrundabfrage, die die serverseitige Inaktivitätsfrist verlängert.

Jede Detailansicht hat verständliches Label, Breadcrumb und Zurückaktion.
Navigieren erhält Tab, Filter, Elterninstanz und ungespeicherte Eingaben oder
fragt vor ihrem Verlust. Stabile Detail-URLs, Browser-Zurück und direkte Aufrufe
müssen funktionieren; URLs für tiefere Elementansichten sind noch offen.
Fokus folgt der neuen Überschrift; echte Tabs erhalten Tab-Tastaturbedienung.

Laden, Fehler mit Wiederholung, Leer und Erfolg folgen [DESIGN.md](DESIGN.md).
Eine leere, erweiterbare Containerliste bietet eine Anlegeaktion; eine feste
leere Liste erklärt die Config-Vorgabe statt eine verbotene Aktion anzubieten.
Formulare zeigen Feldfehler mit Pfad/Instanzkontext und erhalten Entwürfe.
Ausblenden eines Buttons ersetzt keine serverseitige Rechte-/Config-Prüfung.

Statistik und technische Einstellungen bleiben separate Systembereiche.
FAQ/Glossar können als konfigurierte Container erscheinen; spezielle Modul-
Navigation wird gesondert entschieden. Benutzer/Gruppen sind keine Config-Inhalte.
