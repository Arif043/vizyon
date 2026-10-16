# Einfache CMS-Beispielwebsite

Kopie von `starter/`, ergänzt um eine schlichte, serverseitig gerenderte Website.
Startseite, Leistungen, Journal, Kontakt und Impressum stammen aus der kopierten
`config/cms.json`. Die Seite zeigt gespeicherte Werte, keine erfundenen Testinhalte.

## Starten

```sh
composer install --working-dir=example
composer start --working-dir=example
```

Website: <http://localhost:8889>, CMS: <http://localhost:8889/admin>.
Der vorhandene MariaDB-Container muss laufen; die CMS-Migrationen müssen angewendet sein.
`EXAMPLE_PORT=8890 composer start --working-dir=example` wählt einen anderen Port.

Direkt aus `example/` funktioniert auch:

```sh
php -S localhost:8889 -t public public/router.php
```

Für diesen Entwicklungsserver lädt der Bootstrap fehlende Umgebungswerte aus
`example/.env` oder – ohne eigene Datei und ohne gesetzte `DATABASE_WRITE_URL` – aus
`../.env`. Bereits exportierte Werte bleiben erhalten. Lokale HTTP-Cookies werden
automatisch aktiviert; der Website-Origin verwendet den tatsächlichen Server-Port.
PHP liest die Datei als einfache Schlüssel/Wert-Konfiguration ohne Shell-Ausführung
oder Variablenexpansion. Bei einem anderen Webserver bleiben exportierte
Umgebungsvariablen erforderlich. `public/` muss immer der Document Root sein.

Ohne eigene `example/.env` lädt das Startskript die vorhandene `../.env`, sofern
`DATABASE_WRITE_URL` nicht bereits gesetzt ist, und verwendet dann auch `../var/media`.
Damit werden **dieselbe Datenbank, Benutzer und Inhalte wie im bestehenden CMS**
verwendet. Änderungen in beiden CMS-Oberflächen wirken auf dieselben Daten.
Es werden weder Inhalte angelegt noch bestehende Werte überschrieben.

Für eine getrennte Installation: `.env.example` nach `.env` kopieren,
eigene Datenbank konfigurieren; der Speicher liegt dann fest unter `example/var/`. Vor Migrationen
die Werte ausdrücklich in die Shell laden (Composer lädt `.env` nicht automatisch):

```sh
cd example
set -a
. ./.env
set +a
composer migrate
```

Zugangsdaten nie committen. Eigene Medienpfade aus der Root-Konfiguration werden
beim gemeinsamen Start beibehalten.

## Ausprobieren

1. Im CMS anmelden und unter „Inhalt“ eine Seite und einen Abschnitt öffnen.
2. Felder ausfüllen und „Abschnitt speichern“ klicken.
3. Beispielwebsite neu laden: Texte, Zahlen, Datum, Links, Bilder, Videos,
   Bilderserien und verschachtelte Container erscheinen in gespeicherter Reihenfolge.
4. Unter „Allgemein“ Standardtitel/Favicon bearbeiten oder weitere Sprachen aktivieren.
   Einsprachige URLs haben keinen Präfix; mehrsprachige z. B. `/de/leistungen`.

Leere Abschnitte zeigen einen Bearbeitungslink. Inhalte einer Sprache werden nicht
heimlich in andere Sprachen übernommen. Der konfigurierte Blog zeigt bis zu 50
veröffentlichte Beiträge. Zuerst den Entwurf speichern, danach „Veröffentlichen“
wählen. Spätere Entwurfsänderungen werden erst nach „Veröffentlichung aktualisieren“
sichtbar. „Zurückziehen“ behält den Entwurf. Mit `blog.commentsEnabled: true`
erscheint auf Beitragsseiten das Besucherformular. Neue Kommentare warten auf
Freigabe; unter dem Beitragseditor können alle CMS-Gruppen sie moderieren.
Mit `false` wird die Funktion deaktiviert, ohne Kommentare zu löschen.
Die Titel in der Blog-Übersicht verlinken auf eigene Unterseiten, etwa
`/de/journal/gaerten-im-fruehjahr`. Einsprachig entfällt `/de`.
Nach erneutem Veröffentlichen eines geänderten Titels führt die alte URL per 301
zum neuen Namen. Entwürfe besitzen keine erreichbare Beitragsseite.

## Bewusste lokale Entwurfsvorschau

Seitenabschnitte haben noch keinen Veröffentlichungsworkflow. `PreviewService` liest
dort ausdrücklich **Entwürfe** über Doctrine, für Blogs dagegen nur Snapshots
über den Core-Service `PublishedBlog`. Ein sichtbarer Hinweis
und eine Loopback-Zugriffssperre schützen diese lokale Demo. Die Website erhält
standardmäßig `Cache-Control: public, max-age=300` (fünf Minuten), sofern sie keine
eigene Cache-Vorgabe setzt. CMS-Seiten und geschützte APIs nutzen `no-store`. Der Meta-Tag
`robots: noindex, nofollow` steht nur in den CMS-Templates; die Website behält ihre
eigenen SEO-Regeln. Nicht produktiv hinter einem Reverse-Proxy betreiben: Dieser kann
externe Aufrufe als lokale Verbindungen weiterreichen.

Die Core-Standardkonfiguration veröffentlicht weiterhin keine Entwürfe.
`config/dependencies.php` registriert den optionalen Inhaltsprovider von
`WebsiteService`; `src/Feature/Preview/Service/` liest und bereitet Daten vor,
`templates/website/` rendert ausschließlich escaped HTML. Der Router liest
seine Sprach-/Präfixregeln weiterhin aus `var/website/routing.json`.
Der Start initialisiert diese Datei; spätere Sprachänderungen aktualisiert das CMS.
Sprachen daher im Beispiel-CMS auf Port 8889 ändern; die bestehende Installation
auf Port 8888 aktualisiert nur ihre eigene Routingdatei. Ein Neustart synchronisiert sie.

## Tests

Nach `composer install --working-dir=example` im Repository-Root
`composer test:example-website` ausführen. Die Tests verwenden eine temporäre
SQLite-Datenbank und verändern weder CMS-Inhalte noch die laufende Routingdatei.
