# Produkt und Funktionsumfang

## Ziel

Vizyon trennt Struktur, Inhalt und Darstellung. Entwickler definieren in einer
Konfigurationsdatei, welche Inhalte und Elemente verändert werden dürfen.
Redakteure bearbeiten diese Inhalte ohne technische Strukturentscheidungen.
Das angebundene Frontend bestimmt die öffentliche Darstellung.

## Grundprinzipien

- Die Konfiguration ist die maßgebliche Quelle für bearbeitbare Strukturen.
- Inhalte werden als Daten gespeichert und unabhängig vom Frontend ausgeliefert.
- Das CMS erzeugt passende Eingabemasken aus Feldtypen und Regeln.
- Jede Schreiboperation prüft Struktur, Werte und Berechtigungen serverseitig.
- Einfache Abläufe und verständliche Fehlermeldungen stehen im Mittelpunkt.

## Module

Die folgenden Funktionen sind vorgesehen. Detailregeln sind zunächst Vorschläge.

| Modul | Verantwortung | Vorgeschlagener Kernumfang |
| --- | --- | --- |
| Benutzer/Gruppen | Identität und Zugriff | Benutzer verwalten, deaktivieren und Gruppen zuordnen; Rechte über Gruppen vergeben |
| Allgemein | Websiteweite Werte | Standardtitel, Farbschema, allgemeine SEO, Kontaktdaten und Öffnungszeiten bearbeiten |
| Seiten | Dauerhafte Website-Inhalte | Konfigurierte Seiten, Titel, SEO und zugeordnete Sections bearbeiten |
| Beiträge mit Kommentaren | Inhalte innerhalb eines Seitenthemas | Beiträge einer Seite im Texteditor bearbeiten; zugehörige Kommentare darunter anzeigen und moderieren |
| Statistik | Nutzung und redaktionelle Übersicht | Kennzahlen mit Zeitraum, Definition und Datenquelle anzeigen |
| Glossar | Begriffe erklären | Begriffe mit Definition und optionalen Querverweisen pflegen |
| FAQ | Wiederkehrende Fragen beantworten | Fragen und Antworten pflegen und geordnet ausliefern |

Die Konfiguration gliedert sich in `general`, `pages` und `sections`.
Beiträge werden einer Seite als Thema zugeordnet; ihr Konfigurationsmodell
bleibt offen. Glossar und FAQ bleiben im Funktionsumfang, ihre Platzierung
in Navigation und Konfiguration ist noch nicht festgelegt. Identitäten,
Zugriffsregeln und Statistikdefinitionen benötigen eigene Systemmodelle.

## Navigation

Die Startseite bietet die Tabs **Allgemein**, **Seiten**, **Statistik**,
**Benutzer und Gruppen** und **Einstellungen**. Unter Seiten führt die Auswahl
einer Seite in ihre Detailansicht mit Titel, SEO und den Tabs **Sections** und
**Beiträge**. Sections führen zu den konfigurierten editierbaren Elementen;
Beiträge führen zum Texteditor mit darunterliegenden Kommentaren.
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
- Allgemein zeigt die fünf vereinbarten websiteweiten Einstellungsbereiche.
- Die Seitendetails zeigen Titel, SEO sowie Sections und Beiträge als Tabs.
- Eine Section zeigt nur ihre konfigurierten editierbaren Elemente.
- Die Beitragsliste ist auf die ausgewählte Seite begrenzt; der Beitragseditor
  zeigt darunter ausschließlich Kommentare dieses Beitrags.
- Nicht definierte Felder und Elemente werden bei Schreibzugriffen abgewiesen.
- Unberechtigte Benutzer können weder Inhalte noch Administration ändern.
- Öffentliche Abfragen liefern keine Entwürfe oder unfreigegebenen Kommentare.
- Eine ungültige neue Konfiguration lässt die aktive Version funktionsfähig.
- Laden, Fehler mit Wiederholung, leere Ergebnisse und Erfolg sind sichtbar;
  die CMS-Oberfläche folgt [DESIGN.md](DESIGN.md).

## Offene Entscheidungen

- Template-Engine: Twig, Plates oder PHP; MySQL ist als Datenbank festgelegt.
- Konfigurationsformat und Bereitstellung: JSON ist der Ausgangsvorschlag.
- Endgültiges Blog-Schema und Möglichkeit, Beiträge mehreren Seiten zuzuordnen.
- Inhalt des Tabs Einstellungen und Platzierung von Glossar und FAQ.
- Medien-Uploads, geteilte Sections und konkrete Farbschema-Optionen.
- Frontend-Zugriff: öffentlich, authentifiziert oder eine Kombination.
- Kommentarautoren: angemeldete Benutzer oder auch Gäste; Moderationsregeln.
- Statistik: Inhaltszahlen, Seitenaufrufe oder beides; Erfassung und Aufbewahrung.
- Bedarf an Mehrsprachigkeit, Medienverwaltung, Revisionen und mehreren Websites.

Diese zusätzlichen Funktionen sind noch nicht zugesagt. Die Auswahl der
Statistikdaten und die Art der Kommentarautoren beeinflussen das Datenmodell.
