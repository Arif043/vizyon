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
| Seiten | Dauerhafte Website-Inhalte | Konfigurierte Seitentypen, Slugs und erlaubte Elemente mit Inhalten befüllen |
| Beiträge mit Kommentaren | Zeitbezogene Inhalte und Diskussion | Beiträge pflegen und veröffentlichen; Kommentare erfassen, moderieren und freigeben |
| Statistik | Nutzung und redaktionelle Übersicht | Kennzahlen mit Zeitraum, Definition und Datenquelle anzeigen |
| Glossar | Begriffe erklären | Begriffe mit Definition und optionalen Querverweisen pflegen |
| FAQ | Wiederkehrende Fragen beantworten | Fragen und Antworten pflegen und geordnet ausliefern |

Seiten und Beiträge nutzen die konfigurierten Inhaltstypen. Glossar und FAQ
können feste Module mit konfigurierbaren Inhaltsfeldern sein. Identitäten,
Zugriffsregeln und Statistikdefinitionen benötigen eigene Systemmodelle.

## Redaktioneller Ablauf

Vorgeschlagener Veröffentlichungsablauf:

1. Ein berechtigter Benutzer legt einen Inhalt eines vorhandenen Typs an.
2. Das CMS zeigt ausschließlich dessen erlaubte Felder und Elemente.
3. Speichern validiert die Eingaben und erstellt einen Entwurf.
4. Veröffentlichen prüft Pflichtfelder und Veröffentlichungsrechte erneut.
5. Das Frontend kann anschließend die veröffentlichte Fassung abrufen.

Änderungen an einem veröffentlichten Inhalt bleiben bis zur erneuten
Veröffentlichung Entwurf. Zurückziehen entfernt ihn aus der öffentlichen
Auslieferung. Kommentare werden unabhängig vom Beitragsstatus moderiert.

## Abnahmekriterien

- Eine gültige Konfiguration erzeugt passende Bearbeitungsmasken.
- Nicht definierte Felder und Elemente werden bei Schreibzugriffen abgewiesen.
- Unberechtigte Benutzer können weder Inhalte noch Administration ändern.
- Öffentliche Abfragen liefern keine Entwürfe oder unfreigegebenen Kommentare.
- Eine ungültige neue Konfiguration lässt die aktive Version funktionsfähig.
- Laden, Fehler mit Wiederholung, leere Ergebnisse und Erfolg sind sichtbar;
  die CMS-Oberfläche folgt [DESIGN.md](DESIGN.md).

## Offene Entscheidungen

- Datenbank: MySQL oder PostgreSQL; Template-Engine: Twig, Plates oder PHP.
- Konfigurationsformat und Bereitstellung: JSON ist der Ausgangsvorschlag.
- Frontend-Zugriff: öffentlich, authentifiziert oder eine Kombination.
- Kommentarautoren: angemeldete Benutzer oder auch Gäste; Moderationsregeln.
- Statistik: Inhaltszahlen, Seitenaufrufe oder beides; Erfassung und Aufbewahrung.
- Bedarf an Mehrsprachigkeit, Medienverwaltung, Revisionen und mehreren Websites.

Diese zusätzlichen Funktionen sind noch nicht zugesagt. Die Auswahl der
Statistikdaten und die Art der Kommentarautoren beeinflussen das Datenmodell.
