# Lokale Routingdatei

## Zuständigkeiten

Der Website-Router liest ausschließlich `<website-project>/var/website/routing.json`.
Er benötigt weder `GeneralService` noch Doctrine und ruft keine CMS-API auf.
Inhalte, Standardtitel, SEO, Social-Profile und Darstellungswerte bleiben in der
Datenbank. Medien bleiben optimierte Dateien mit DB-Metadaten.

Die Datei enthält nur Formatversion, aktive Sprachen/Standardsprache, die
abgeleitete Präfixregel und veröffentlichte Seitenpfade. Templates, Benutzer,
Zugangsdaten und Inhaltswerte werden nicht exportiert. Sie liegt außerhalb
von `public/`, im Website-Projekt statt im Core-Paket und wird nicht eingecheckt.
Die Datei ist generiert und wird nicht manuell bearbeitet.

## Initialisierung und Config-Änderungen

Beim Öffnen des angemeldeten Dashboards (`GET /api/v1/dashboard`) erzeugt das
CMS die Datei automatisch aus gespeicherten Spracheinstellungen und den Pfaden
aus `config/website.php`. Jeder Dashboard-Aufruf gleicht diese Werte erneut ab:
neue, entfernte und geänderte Seitenpfade werden beim nächsten CMS-Aufruf aktiv.
Identische Dateien werden nicht ersetzt. Fehlende oder beschädigte Dateien und
unvollständige Veröffentlichungen werden dabei ebenfalls repariert.

Es ist kein Composer-Befehl für den normalen CMS-Betrieb erforderlich.
`composer routing:publish` (alternativ `php vendor/bin/vizyon routing:publish`)
bleibt ein optionales Entwickler-/Reparaturwerkzeug, etwa wenn ein Deployment
ohne anschließenden Dashboard-Aufruf sofort neue Pfade aktivieren soll.
Das Register ist weiterhin eine Frontend-Anbindung, kein implementierter
CMS-Config-Interpreter oder Veröffentlichungsworkflow.

Normale Website-Anfragen lesen danach nur die Datei für Routing/Weiterleitungen.
Erst das Rendering einer gültigen Seite lädt Website-Einstellungen/Inhalte
aus der Datenbank. Unbekannte Seiten und Sprachalias-Redirects benötigen keine DB.
Ohne konfigurierte Seiten bleibt `/` eine 404, auch ohne Snapshot.

## Aktualisierung im CMS

Alle angemeldeten Benutzer können den automatischen Abgleich beim Dashboard-Laden
auslösen; dabei werden ausschließlich bereits gespeicherte Einstellungen und
vertrauenswürdige Projekt-Config veröffentlicht. Sprachen ändern dürfen weiterhin
nur Administratoren. Anonyme Anfragen, die öffentliche General-API und Website-
Besuche erzeugen keine Datei und lösen keine Routing-DB-Abfrage aus.

Speichern von „Sprache und Darstellung“ veröffentlicht Routing automatisch:

1. Exklusive Schreibsperre erwerben und einen vollständigen Snapshot validieren.
2. Temporäre Datei im selben Verzeichnis vollständig schreiben und synchronisieren.
3. Einstellungen mit der bestehenden Doctrine-Transaktion speichern.
4. Snapshot durch atomaren `rename` aktivieren und die Sperre freigeben.

Leser benötigen keine Sperre und sehen nur die alte oder die neue vollständige
Generation. CLI-Rebuilds lesen DB-Einstellungen erst innerhalb derselben Sperre;
sie können dadurch keinen zuvor gelesenen älteren Stand später veröffentlichen.
Nicht routingrelevante Darstellungsänderungen schreiben eine identische Datei
nicht erneut. Titel-, SEO-, Social- und Inhaltsänderungen lösen keinen Export aus.

## Fehler und Wiederholung

Validierungs-/Vorbereitungsfehler verändern weder aktive Datei noch Einstellungen.
Schlägt ein DB-Commit fehl, wird die temporäre Datei verworfen. Schlägt die
Aktivierung nach erfolgreichem Commit fehl, bleibt die alte Routingdatei aktiv;
das CMS liefert `503 routing_publication_failed` und erklärt, dass die DB-Werte
bereits gespeichert sind. „Erneut versuchen“ wiederholt den bestehenden Save.
Auch erneutes Laden des Dashboards repariert die Veröffentlichung automatisch.
Der vorhandene Dashboard-Fehlerzustand bietet hierfür „Erneut versuchen“.

Dateisystem und DB bilden keine gemeinsame Transaktion: Ein Prozessabbruch
zwischen Commit und Aktivierung wird beim nächsten Dashboard-Aufruf repariert.
Fehlende, beschädigte oder nicht unterstützte Snapshots (`routing_unavailable`)
und abweichende Config-Pfade (`routing_outdated`) liefern für öffentliche
Webseiten eine HTML-Fehlerseite mit HTTP 503 und „Erneut versuchen“. Die
Fehlerseite benötigt weder die Routingdatei noch eine Datenbankverbindung.
Betreiber können die Datei über das Dashboard oder
`vendor/bin/vizyon routing:publish` neu veröffentlichen.
Unsichere URLs bleiben 404; reservierte CMS-/Infrastrukturpfade sind unzulässig.

CMS-PHP und CLI benötigen passende Schreibrechte für `var/website` und die
Schreibsperre; vorzugsweise unter demselben Unix-Benutzer ausführen. Das
Verzeichnis/der Snapshot werden mit 0750/0640 angelegt. `var/` bei Deployments
erhalten und nicht öffentlich ausliefern; bei mehreren Servern ist der Snapshot
auf allen Instanzen konsistent bereitzustellen.

## JavaScript-Routing

Website-Templates erhalten `$routingSettings` mit `routing` und `pages` aus
dem veröffentlichten Snapshot. Diese Werte können sicher als JSON eingebettet
und vom externen JS-Modul verwendet werden:

```js
const router = new WebsiteRouter(settings.routing, settings.pages);
```

Beim Einbetten `json_encode` mit `JSON_HEX_TAG`, `JSON_HEX_AMP`, `JSON_HEX_APOS`
und `JSON_HEX_QUOT` verwenden. Nicht `general.routing` aus der DB/API als
Frontend-Routingquelle verwenden: Dieser Wert beschreibt die gespeicherten
CMS-Einstellungen und kann nach einem Publikationsfehler vom aktiven Stand abweichen.

## Tests

`composer test:routing-snapshot`: Routingdaten ohne Inhalte, atomare Ersetzung,
Rollback, unveränderte Dateien, parallele Writer/Reader und HTTP-Routing mit
verbotener Doctrine-Initialisierung. `composer test:routing-publication`:
automatische CMS-Initialisierung, Config-Abgleich, Reparatur, CMS-Saves,
Schreibfehler, Commit-Reihenfolge, Retry, Rechte und Inhaltsabgrenzung.
`composer test:routing-publish-cli`: Initialisierung aus einem separaten
Website-Projekt mit isolierter Datenbank. Keine Migration erforderlich.
