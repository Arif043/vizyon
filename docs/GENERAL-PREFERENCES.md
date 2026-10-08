# Allgemein – Profile, Sprache und Darstellung

## Status und Abgrenzung

Diese Bereiche sind beschlossene, noch nicht implementierte CMS-Funktionen.
Wie Standardtitel, Favicon und allgemeines SEO besitzen sie feste Felder und
Validierung außerhalb der Config. Die Werte sind editierbar und werden über
Doctrine gespeichert. `general.social_profiles` und `general.presentation`
sind für diese Systemfunktionen reserviert.

## Social-Media-Profile

Unter **Allgemein → Social-Media-Profile** wird eine geordnete Liste gepflegt.
Jeder Eintrag enthält einen Anzeigenamen und eine vollständige HTTPS-Profil-URL,
beispielsweise Instagram, LinkedIn oder YouTube. Weitere Plattformen benötigen
keine Config-Änderung. Einträge lassen sich hinzufügen, ändern, entfernen und
mit tastaturbedienbaren Aktionen umsortieren; ihre IDs bleiben dabei stabil.

Leere Listen sind zulässig. Anzeigenamen sind Pflichtfelder; URLs mit
Zugangsdaten, Steuerzeichen oder anderen Protokollen werden abgewiesen.
Das CMS führt keine URL-Abrufe aus. Das Frontend entscheidet über die Darstellung
der Links und escaped Namen/URLs. Diese Werte erzeugen keine SEO- oder
Open-Graph-Tags und sind unabhängig von `twitterSite` im SEO-Dialog.

## Sprache und Darstellung

Unter **Allgemein → Sprache und Darstellung** gibt es feste Auswahlfelder:

| Feld | Bedeutung | Beispiel |
| --- | --- | --- |
| Standardsprache | Sprache der Website, gültiger BCP-47-Sprachtag | `de-DE` |
| Zeitzone | IANA-Zeitzone für die Anzeige von Zeitpunkten | `Europe/Berlin` |
| Datumsformat | Auswahl aus zentralen Formatvorgaben | `09.10.2026` oder `2026-10-09` |
| Uhrzeitformat | 24- oder 12-Stunden-Anzeige | `14:30` oder `2:30 PM` |

Beispiele sind keine automatisch gespeicherten Startwerte. Erlaubte Sprachen,
Formatkennungen und initiale Vorgaben werden bei der Implementierung festgelegt.
Keine frei ausführbaren Format-Ausdrücke; die API überträgt stabile Kennungen,
nicht PHP-spezifische Formatstrings.

Zeitpunkte werden in UTC gespeichert und erst zur Anzeige umgerechnet.
Reine Datumswerte der Config bleiben unverändert, ohne Zeitzonenverschiebung.
Die Standardsprache steuert die Website-Ausgabe und deren `lang`-Attribut;
sie erzeugt weder Übersetzungen noch mehrsprachige Inhalte und ändert nicht
automatisch die Sprache der CMS-Oberfläche.

## Bedienung und Speicherung

Beide Bereiche sind separate, kompakte Formulare unter Allgemein. Nur
Administratoren dürfen speichern; andere Gruppen sehen sie schreibgeschützt.
Native Fetch-Aufrufe benötigen Session, CSRF-Schutz und serverseitige Validierung.
Jedes Formular behandelt Laden, Fehler mit Wiederholung, leere Werte und Erfolg.
Fehler erhalten Eingaben; Speichern ersetzt ausschließlich den jeweiligen Bereich.

Die öffentliche allgemeine Lese-API soll die festen Felder `socialProfiles`
und `presentation` zusätzlich ausliefern, nicht unter `data.elements`.
Das angebundene Frontend muss die Vorgaben ausdrücklich übernehmen.
Neue Schreibrouten und Doctrine-Migrationen folgen erst bei der Implementierung;
bestehende Titel-, Favicon- und SEO-Werte bleiben unberührt.
