# Docker für Entwicklung und Test

Nur lokal verwenden, nicht für Produktion. Die Passwörter in `compose.yaml` sind
Entwicklungswerte, alle Ports sind nur an `127.0.0.1` gebunden.

## Start

```sh
docker compose up -d --build
docker compose ps            # app muss "healthy" sein
docker compose logs -f app
```

Der erste Start installiert die Composer-Pakete in ein eigenes Volume und führt die
Migrationen aus; bei jedem weiteren Start von `app` laufen ausstehende Migrationen mit.
Der Quellcode ist eingebunden, Änderungen wirken sofort. Nach Änderungen an
`composer.lock`: `docker compose restart app`. Nach Änderungen an `Dockerfile` oder
`docker/`: `docker compose up -d --build`.

| Dienst | Aufgabe |
| --- | --- |
| `app` | Apache mit PHP 8.4 (wie in Produktion, `.htaccess` gilt); liefert die Beispiel-Website und Vizyon |
| `db` | MariaDB |
| `mailpit` | nimmt jede E-Mail an, stellt nichts zu |
| `mail-cron` | `vizyon mail:send` jede Minute |
| `media-worker` | verarbeitet hochgeladene Medien |

## Adressen

- Beispiel-Website: http://localhost:8180
- CMS: http://localhost:8180/admin
- Status: http://localhost:8180/health
- Mailpit: http://localhost:8125 (SMTP 127.0.0.1:1125)
- MariaDB: 127.0.0.1:3316, Datenbank und Benutzer `vizyon`

## Erste Einrichtung

```sh
docker compose exec app php docker/site/seed.php
```

Das Skript richtet die leere Installation ein: Testadministrator
(`VIZYON_DEV_USERNAME` und `VIZYON_DEV_PASSWORD` in `compose.yaml`), Deutsch,
die Texte der Beispiel-Website, die Terminart „Erstgespräch“, einen
Ratgeber-Beitrag und zwei Lead-Magnete mit eigener Seite und Funnel. Auf einer
schon eingerichteten Installation bricht es ab. Wer lieber von Hand beginnt,
öffnet `/admin` und registriert den ersten Administrator selbst.

Eine `.env` im Projekt wirkt in den Containern nicht: `compose.yaml` setzt alle
Variablen selbst. Auch `var/` und `vendor/` sind eigene Volumes, getrennt von den
Ordnern auf dem Rechner.

## Beispiel-Website

`docker/site/` ist ein kleines Website-Projekt („Klarwerk“), das Vizyon aus
diesem Arbeitsverzeichnis einbindet. Es gehört nicht zum Release-Paket.

| Datei | Inhalt |
| --- | --- |
| `config/cms.json`, `config/website.php` | Seiten und ihre Felder: Start, Ratgeber, Termin, Impressum, Datenschutz; Funnel-Vorlage „Landingpage“ |
| `templates/website/site.php`, `pages/` | Layout und Seiten |
| `templates/website/funnel/` | Funnel-Vorlagen: Landingpage und Formularseite |
| `public/css/site.css` | Gestaltung auf den Tokens von `theme.css` |
| `content/` | Starttexte für `vizyon content:import` |
| `seed.php` | Einrichtung mit Lead-Magneten und Funnels |

| Funnel | Formularseite | Quellen | Danach |
| --- | --- | --- | --- |
| Checkliste Website-Start | `/checkliste` | LinkedIn (`?utm_source=linkedin`), Startseite, Ratgeber-Beitrag | Angebot Erstgespräch (`/termin`), E-Mails an Tag 0 und 2 |
| Vorlage Angebots-E-Mail | `/vorlage` | Newsletter (`?utm_source=newsletter`) | Angebot Erstgespräch, E-Mail an Tag 1 |

Ausprobieren: `/checkliste?utm_source=linkedin` öffnen, eintragen, den Link in
Mailpit anklicken und die Datei laden. Die Zahlen stehen danach unter
`/admin#funnels`. Befehle von Vizyon laufen im Website-Projekt:

```sh
docker compose exec -w /app/docker/site app php /app/bin/vizyon mail:send
```

## E-Mails

```sh
docker compose exec -w /app/docker/site app php /app/bin/vizyon mail:send            # sofort senden
docker compose exec -w /app/docker/site app php /app/bin/vizyon mail:send --status
docker compose logs mail-cron
```

Vor der ersten Einrichtung meldet `mail-cron` jede Minute Fehler wie „The
EntityManager is closed“. Sie verschwinden, sobald der erste Administrator
angelegt ist.

## Tests

```sh
docker compose exec app composer test:funnel-signup
docker compose exec app composer test:bootstrap
docker compose exec app composer analyse
```

Die JavaScript-Tests brauchen Node.js und laufen auf dem Rechner.

Zwei Tests brauchen eine echte MariaDB und Mailpit unter `127.0.0.1`. Sie laufen
auf dem Rechner gegen die Container, mit einer eigenen Testdatenbank:

```sh
docker compose exec db mariadb -uroot -proot-dev-only -e "CREATE DATABASE IF NOT EXISTS vizyon_test; GRANT ALL ON vizyon_test.* TO 'vizyon'@'%';"
export TEST_DATABASE_URL='mysql://vizyon:vizyon-dev-only@127.0.0.1:3316/vizyon_test?charset=utf8mb4'
export TEST_SMTP_HOST=127.0.0.1 TEST_SMTP_PORT=1125 TEST_SMTP_API_PORT=8125
composer test:mail-integration
composer test:appointment-booking-race
```

Tests ohne Server und ihre Fakes beschreibt [TESTING.md](TESTING.md).

## Daten zurücksetzen

```sh
docker compose down        # Container entfernen, Daten bleiben
docker compose down -v     # zusätzlich Datenbank, var/ und vendor/ unwiderruflich löschen
```

Danach neu starten und `seed.php` erneut ausführen. Nur die Daten, ohne `vendor/`:

```sh
docker compose down && docker volume rm vizyon-dev_db vizyon-dev_site-var
```

## Ports ändern

```sh
VIZYON_HTTP_PORT=9000 VIZYON_MAILPIT_PORT=9025 docker compose up -d
```

Variablen: `VIZYON_HTTP_PORT`, `VIZYON_DB_PORT`, `VIZYON_SMTP_PORT`,
`VIZYON_MAILPIT_PORT`. Dauerhaft in eine `.env` neben `compose.yaml` schreiben.

Die Testinstanz hat keine Stripe-Schlüssel: Bestellungen im Verkaufs-Funnel „Website-Audit“ laufen über eine gekennzeichnete Testseite ([SALES.md](SALES.md)).
