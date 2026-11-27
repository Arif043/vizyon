# robots.txt

Administratoren bearbeiten unter **Allgemein → robots.txt → Regeln bearbeiten**
die Crawling-Regeln in einem kompakten Dialog. Speichern wirkt sofort, unabhängig
von Inhaltsentwürfen, und gilt für alle Website-Sprachen. Änderungen werden per
AJAX gespeichert; Ladezustand, Feldfehler mit Wiederholung und Snackbar nutzen
die gemeinsamen CMS-Komponenten. Schließen erhält lokale Eingaben.

## Routen und Speicherung

- `GET /robots.txt` und `HEAD /robots.txt`: öffentliche UTF-8-Textantwort ohne Session,
  Sprachpräfix oder Weiterleitung; `Cache-Control: no-cache, max-age=0`.
- `GET /api/v1/admin/settings/robots`: aktuelle Regeln, Standardvorlage und öffentlicher Pfad.
- `POST /api/v1/admin/settings/robots`: `{"content":"User-agent: *\nDisallow: /intern/\n"}`;
  Administratorrechte und bei Cookie-Sitzungen `X-CSRF-Token` erforderlich.

Doctrine speichert die Regeln in `cms_website_settings.robots_txt`. Öffentliche
Lesezugriffe verwenden die vorhandene Read-only-Verbindung; Speichern verwendet
eine Transaktion auf der Schreibverbindung. Migration: `Version20261030090000`.
Andere Einstellungen bleiben unverändert. Es wird keine physische Datei angelegt.

`content: null` aktiviert die Standardvorlage; `content: ""` liefert bewusst eine
leere Datei. Erlaubt ist UTF-8-Text bis 65.535 Bytes inklusive Zeilenende, ohne
binäre Steuerzeichen. Zeilenenden werden normalisiert. Crawler-spezifische
Erweiterungen werden nicht durch eine starre Direktivenliste eingeschränkt;
es findet keine vollständige semantische Prüfung der Regeln statt.

## Standardvorlage und Betrieb

Die Vorlage verwendet `User-agent: *`, sperrt die Installationspfade `/admin`
und `/api` und ergänzt bei gesetztem `WEBSITE_ORIGIN` die absolute Sitemap-URL.
Sie berücksichtigt `APP_BASE_PATH`; sie sperrt keine Website-Assets oder Medien.
Eigene Regeln ersetzen die Vorlage vollständig. Keine vertraulichen Werte eintragen.

Eine vorhandene `public/robots.txt` wird vom Webserver typischerweise vor PHP
ausgeliefert und überlagert diese Route. Solche Dateien bewusst entfernen oder
die Webserver-Konfiguration anpassen. Bei Installation in einem Unterverzeichnis
muss der Betreiber die maßgebliche `/robots.txt` am Domain-Root bereitstellen;
`/site/robots.txt` ersetzt sie für Crawler nicht automatisch.

`robots.txt` steuert Crawling, ist aber weder Zugriffsschutz noch zuverlässiger
Indexierungsausschluss. Dafür Authentifizierung beziehungsweise `noindex` verwenden.
Eine per `Disallow` gesperrte URL rufen Crawler nicht ab, daher sehen sie dort auch
kein `noindex`; verlinkte URLs können ohne Beschreibung im Index landen. Zum
Entfernen aus der Suche die URL crawlen lassen und `noindex` setzen. Die
Verwaltung weist darauf am robots.txt-Feld, an „Suchmaschinen“ und am
Seitenfeld `seo.robots` hin (`tests/robots-noindex.mjs`).
Crawler können ihre eigene Cache-Dauer verwenden; Änderungen sind dort nicht
garantiert sofort wirksam. Siehe [Google Search Central](https://developers.google.com/search/docs/crawling-indexing/robots/intro).
Die lokale Example-Website behält ihre strengeren Vorschau-Header (`no-store`
und `X-Robots-Tag: noindex, nofollow`), unabhängig von dieser Crawling-Konfiguration.

## Sitemap-Verweis

Bei der Auslieferung hängt das CMS `Sitemap: <WEBSITE_ORIGIN><Basis>/sitemap.xml` an,
sobald eine Sitemap existiert und der Text noch keine eigene `Sitemap:`-Zeile enthält.
Der bearbeitbare Text und die Standardvorlage enthalten die Zeile nicht mehr; ältere
gespeicherte Texte mit Zeile bleiben unverändert und erhalten keine zweite.
Der Dialog zeigt den Sitemap-Status (aktiv mit URL-Anzahl oder Grund). Details:
[GENERAL-SEO.md](GENERAL-SEO.md#sitemap-automatisch).
