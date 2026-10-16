# Example 2

Eigenständiges lokales Website-Projekt aus der Starter-Struktur. Es nutzt den
Vizyon-Core als Composer-Path-Paket, nicht eine Kopie des CMS-Quellcodes.

- MariaDB: derselbe Server und dieselbe Datenbank `vizyon` wie das bestehende Example.
- Tabellen: Präfix `example2_` vorbereitet; noch keine Tabellen angelegt.
- Benutzer: noch keine Konten oder Administratoren angelegt.
- Sitzung: eigener Cookie-Name `vizyon_example2_session`, da Cookies nicht nach Port getrennt sind.
- Medien, Routing und Pepper: ausschließlich unter `example2/var/`.
- Zugriff: lokal auf `127.0.0.1`/`::1`, nicht für öffentliche Deployments gedacht.

## Vorbereitung

Das Projekt ist nur vorbereitet, nicht installiert. Dependencies und Assets sind
vorhanden; Migrationen und Ersteinrichtung wurden nicht ausgeführt.

```sh
cd example2
composer install
```

`composer install` veröffentlicht nur die Core-Assets und richtet keine Tabellen ein.

## Spätere Installation

Erst wenn die Installation tatsächlich eingerichtet werden soll:

```sh
composer migrate -- --no-interaction
composer routing:publish
composer start
```

Website: http://localhost:8890/  
CMS: http://localhost:8890/admin  
Ersteinrichtung: http://localhost:8890/admin/register

Nach der Registrierung unter „Allgemein → Sprache und Darstellung“ die erste
Website-Sprache auswählen. Bis dahin liefert die Website-Startseite bewusst 404,
weil das CMS noch keine Sprache und damit keine veröffentlichten Sprachrouten hat.
Die CMS-Anmeldung und Einrichtung funktionieren bereits davor.

Ohne eigene `.env` werden ausschließlich `DATABASE_URL` und `DATABASE_READ_URL`
aus der privaten `../.env` übernommen. Es werden keine Zugangsdaten kopiert oder
versioniert. Eine eigene `.env` kann anhand von `.env.example` angelegt werden.
`example2_` ist vorab konfiguriert, damit die bestehenden Konten in `auth_users`
nicht mit dieser Installation verwechselt werden. Den Präfix nach der Einrichtung
nicht ändern. Wiederholte Migrationen behalten die vorhandenen Daten.

Die kleine Startseite erhält Standardtitel, SEO und Favicons über die CMS-
Website-Integration, ohne eigene Datenbankzugriffe. Inhaltselemente können später
in `config/cms.json` ergänzt werden.

Der Pepper wird erst beim Anlegen des ersten Administrators erzeugt.
`var/secrets/password-pepper` anschließend separat geschützt sichern.
