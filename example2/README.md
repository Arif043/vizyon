# Example 2

Eigenständiges lokales Website-Projekt aus der Starter-Struktur. Es nutzt den
Vizyon-Core als Composer-Path-Paket, nicht eine Kopie des CMS-Quellcodes.

- MariaDB: derselbe Server und dieselbe Datenbank `vizyon` wie das bestehende Example.
- Tabellen: Präfix `example2_` vorbereitet; noch keine Tabellen angelegt.
- Benutzer: noch keine Konten oder Administratoren angelegt.
- Sitzung: eigener Cookie-Name `vizyon_example2_session`, da Cookies nicht nach Port getrennt sind.
- Medien, Routing und Pepper: ausschließlich unter `example2/var/`.
- Zugriff: lokal auf `127.0.0.1`/`::1`, nicht für öffentliche Deployments gedacht.
- Indexierung: `noindex, nofollow` steht in den CMS-HTML-Templates, nicht auf der Website.
- Caching: öffentliche HTML-Seiten verwenden standardmäßig `public, max-age=300` (fünf Minuten); eigene Cache-Vorgaben haben Vorrang. CMS-Seiten und geschützte APIs verwenden `no-store`.

## Vorbereitung

Das Projekt ist nur vorbereitet, nicht installiert. Dependencies und Assets sind
vorhanden; Migrationen und Ersteinrichtung wurden nicht ausgeführt.

```sh
cd example2
cp .env.example .env
# In .env die Zugangsdaten und WEBSITE_ORIGIN konfigurieren.
composer install
```

`composer install` veröffentlicht nur die Core-Assets und richtet keine Tabellen ein.

## Ersteinrichtung

Server starten, anschließend die Ersteinrichtung im Browser abschließen:

```sh
composer start
```

Website: http://localhost:8890/  
CMS: http://localhost:8890/admin  
Ersteinrichtung: http://localhost:8890/admin/register

Ohne Tabellen führt das Dashboard automatisch zur Registrierung. Erst das
Absenden einer gültigen ersten Registrierung legt die Tabellen mittels Doctrine-
Migrationen und den Administrator an. Vorher werden keine Tabellen erstellt.

Nach der Registrierung unter „Allgemein → Sprache und Darstellung“ die erste
Website-Sprache auswählen. Bis dahin liefert die Website-Startseite bewusst 404,
weil das CMS noch keine Sprache und damit keine veröffentlichten Sprachrouten hat.
Die CMS-Anmeldung und Einrichtung funktionieren bereits davor.

Alle installationsspezifischen Umgebungsvariablen stehen in der privaten `.env`.
Der PHP-Loader liest ausschließlich diese Datei, ohne Rückgriff auf `../.env`.
Bereits gesetzte Prozessvariablen haben Vorrang. Zugangsdaten werden nicht
versioniert. `.env.example` dokumentiert die benötigten Werte. Die Verzeichnisse
sind im PHP-Code festgelegt: `var/media`, `var/secrets` und `var/comment-limits`.
`WEBSITE_ORIGIN` muss zum verwendeten Serverport passen.
Das Präfixfeld bei der Erstregistrierung ist leer und editierbar. Wähle dort
beispielsweise `example2_`, wenn mehrere Installationen dieselbe Datenbank nutzen.
Die `.env` enthält keine Präfixvorgabe. Die Auswahl wird privat in
`var/database/prefix.json` gespeichert und nach der Einrichtung nicht mehr geändert.
Wiederholte Migrationen behalten die vorhandenen Daten.

Die kleine Startseite erhält Standardtitel, SEO und Favicons über die CMS-
Website-Integration, ohne eigene Datenbankzugriffe. Inhaltselemente können später
in `config/cms.json` ergänzt werden.

Der Pepper wird erst beim Anlegen des ersten Administrators erzeugt.
`var/secrets/password-pepper` anschließend separat geschützt sichern.
