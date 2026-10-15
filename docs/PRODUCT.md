# Produkt und Funktionsumfang

## Ziel

Vizyon trennt Struktur, Inhalt und Darstellung. Entwickler definieren in einer
Konfigurationsdatei, welche Inhalte und Elemente verändert werden dürfen.
Redakteure bearbeiten diese Inhalte ohne technische Strukturentscheidungen.
Das angebundene Frontend bestimmt die öffentliche Darstellung.

## Grundprinzipien

- Die Konfiguration ist die maßgebliche Quelle für bearbeitbare Strukturen;
  Standardtitel, Favicon, allgemeines SEO, Social-Media-Profile sowie Sprache/
  Darstellung sind feste, implementierte Ausnahmen.
- Inhalte werden als Daten gespeichert und unabhängig vom Frontend ausgeliefert.
- Das CMS erzeugt passende Eingabemasken aus Feldtypen und Regeln.
- Jede Schreiboperation prüft Struktur, Werte und Berechtigungen serverseitig.
- Einfache Abläufe und verständliche Fehlermeldungen stehen im Mittelpunkt.

## Module

Die folgenden Funktionen sind vorgesehen. Detailregeln sind zunächst Vorschläge.

| Modul | Verantwortung | Vorgeschlagener Kernumfang |
| --- | --- | --- |
| Benutzer/Gruppen | Identität und Zugriff | Benutzer verwalten, deaktivieren und Gruppen zuordnen; Rechte über Gruppen vergeben |
| Allgemein | Websiteweite Werte | Feste Website-Basis, SEO, Social-Profile und Sprache/Darstellung plus konfigurierte zusätzliche Elemente |
| Seiten | Dauerhafte Website-Inhalte | Konfigurierte Seiten, Titel, SEO und zugeordnete Sections bearbeiten |
| Beiträge mit Kommentaren | Inhalte innerhalb eines Seitenthemas | Beiträge im Texteditor bearbeiten; Kommentare über den rechten Link der Beitragsliste separat moderieren |
| Statistik | Nutzung und redaktionelle Übersicht | Kennzahlen mit Zeitraum, Definition und Datenquelle anzeigen |
| Glossar | Begriffe erklären | Begriffe mit Definition und optionalen Querverweisen pflegen |
| FAQ | Wiederkehrende Fragen beantworten | Fragen und Antworten pflegen und geordnet ausliefern |

Die Config gliedert sich in `general` und `content`. Seiten unter `content`
enthalten Seitentitel, SEO, Beitragsfreigabe und Abschnitte. Abschnitte enthalten
Text, Zahl, Datum, Bild, Video, Bilderserie, Link oder Container. Container sind
rekursiv zusammensetzbar und optional wiederholbar; Hinzufügen, Löschen und
Sortieren werden separat freigegeben. Beiträge gehören zu genau einer Seite.
FAQ und Glossar können als wiederholbare Container definiert werden;
spezifische Modulansichten bleiben offen. Identitäten,
Zugriffsregeln und Statistikdefinitionen benötigen eigene Systemmodelle.

## Navigation

Die Startseite bietet die Tabs **Allgemein**, **Seiten**, **Statistik**,
**Benutzer und Gruppen** und **Einstellungen**. Unter Seiten führt die Auswahl
einer Seite in ihre Detailansicht: Titel und SEO erscheinen, wenn konfiguriert,
neben **Sections** und dem optional freigegebenen Tab **Beiträge**.
Sections führen zu den konfigurierten editierbaren Elementen; Beiträge führen
zum Texteditor. Der Link „Kommentare“ rechts in der Beitragsliste führt zur
eigenen Kommentarverwaltung; öffentliche Kommentare benötigen eine Freigabe.
Der vollständige Ablauf steht in [NAVIGATION.md](NAVIGATION.md).

## Redaktioneller Ablauf

Vorgeschlagener Veröffentlichungsablauf:

1. Ein berechtigter Benutzer wählt eine konfigurierte Seite oder Section
   beziehungsweise einen Beitrag der Seite aus.
2. Das CMS zeigt ausschließlich dessen erlaubte Felder und Elemente.
3. Speichern validiert die Eingaben und erstellt einen Entwurf.
4. Veröffentlichen prüft Pflichtfelder und Veröffentlichungsrechte erneut.
5. Das Frontend kann anschließend die veröffentlichte Fassung abrufen.

Änderungen an einem veröffentlichten Inhalt bleiben bis zur erneuten
Veröffentlichung Entwurf. Zurückziehen entfernt ihn aus der öffentlichen
Auslieferung. Kommentare werden unabhängig vom Beitragsstatus moderiert.

## Abnahmekriterien

- Eine gültige Konfiguration erzeugt passende Bearbeitungsmasken.
- Allgemein zeigt die feste Website-Basis einschließlich Social-Profilen und
  Sprache/Darstellung sowie nur die in `general` definierten
  zusätzlichen Elemente und Container.
- Die Seitendetails zeigen konfigurierte Titel-/SEO-Felder, Sections und bei
  Freigabe Beiträge als Tab.
- Eine Section zeigt nur ihre konfigurierten editierbaren Elemente.
- Die Beitragsliste ist auf die ausgewählte Seite begrenzt; „Kommentare“ rechts
  öffnet ausschließlich Kommentare dieses Beitrags. Der Editor bleibt separat.
- Nicht definierte Felder und Elemente werden bei Schreibzugriffen abgewiesen.
- Labels stammen aus der Config; Typen und Zusatzregeln validieren Werte.
- Containerinstanzen/Untercontainer besitzen stabile IDs; Umsortieren verändert
  keine Werte oder Elternzuordnungen.
- Instanzaktionen prüfen Config-Freigabe, Anzahlgrenzen und Benutzerrechte.
- Unberechtigte Benutzer können weder Inhalte noch Administration ändern.
- Öffentliche Abfragen liefern keine Entwürfe oder unfreigegebenen Kommentare.
- Eine ungültige neue Konfiguration lässt die aktive Version funktionsfähig.
- Laden, Fehler mit Wiederholung, leere Ergebnisse und Erfolg sind sichtbar;
  die CMS-Oberfläche folgt [DESIGN.md](DESIGN.md).

## Offene Entscheidungen

- Bereitstellung/Aktivierung des vereinbarten JSON-Vertrags v1.
- Beitragseditor, Entwürfe/Veröffentlichung und Kommentarannahme.
- Inhalt des Tabs Einstellungen und Platzierung von Glossar und FAQ.
- Wiederverwendbare Definitionen/Referenzen über mehrere Config-Pfade;
  v1 verwendet verschachtelte Definitionen mit getrennten Werten.
- Frontend-Zugriff: öffentlich, authentifiziert oder eine Kombination.
- Kommentarautoren: angemeldete Benutzer oder auch Gäste; Moderationsregeln.
- Statistik: Inhaltszahlen, Seitenaufrufe oder beides; Erfassung und Aufbewahrung.
- Bedarf an Mehrsprachigkeit, Medienverwaltung, Revisionen und mehreren Websites.

Diese zusätzlichen Funktionen sind noch nicht zugesagt. Die Auswahl der
Statistikdaten und die Art der Kommentarautoren beeinflussen das Datenmodell.
