# PHP-Entwicklung

## Installation

Der optionale Tabellenpräfix wird ausschließlich in der Oberfläche bei der
Erstregistrierung festgelegt, ohne Vorgabe aus der `.env`. Ablauf, Speicherdatei und Tests:
[TABLE-PREFIX.md](TABLE-PREFIX.md).

Das Projekt verwendet Composer. `composer.json` definiert die Abhängigkeiten,
`composer.lock` fixiert die installierten Versionen und wird mit versioniert.
`vendor/` wird nicht eingecheckt.

Eigene CSS-Quellen liegen unter `resources/css/`. Nach Änderungen `npm run build:css`
ausführen: Lightning CSS minifiziert und ergänzt nötige Browser-Anpassungen nach
`public/assets/css/`. Diese generierten Dateien werden mit versioniert; nicht
direkt bearbeiten. Die URLs und die Reihenfolge der Stylesheets bleiben erhalten.
Zielversionen: Chrome/Edge 109, Firefox 115 und Safari/iOS 15.6 oder neuer.
`npm run check:css` erkennt fehlende oder veraltete Ausgaben ohne Änderungen.
CI baut CSS; der Release-Build erzeugt es vor der Archivierung neu.
Apache lässt CMS-Assets durch `Cache-Control: no-cache` vor Wiederverwendung
prüfen; bei Nginx dieselbe Regel ausschließlich für `/assets/vizyon/` setzen.
`no-cache` erlaubt Speichern mit Revalidierung, ohne Website-eigene Assets oder
öffentliche Seiten auf `no-store` zu setzen. Nach Updates bereits zuvor
gecachter, unversionierter Skripte einmal vollständig neu laden.
Fremdbibliotheken unter `public/assets/vendor/` werden nicht umgeschrieben.

Der optionale Jimp-Bildeditor wird mit `npm ci` und `npm run build:images`
gebaut (Node.js ab Version 20). Das fertige lokale Worker-Bundle wird versioniert;
der PHP-Server benötigt kein Node.js. `npm test` prüft die JavaScript-Module.
Details und isolierte Browser-Fixture: [IMAGE-EDITOR.md](IMAGE-EDITOR.md).
`npm run build` baut CSS und Bildeditor gemeinsam. Node.js und Lightning CSS
werden nur beim Build benötigt, nicht auf dem PHP-Webspace oder beim
Asset-Publishing einer installierten Website.

Snackbars lassen sich ohne Datenbankänderungen mit
`php -S 127.0.0.1:8897 tests/fixtures/snackbar-router.php` prüfen. Die isolierte
Fixture liefert nur ihre explizit freigegebenen Assets; nach der Prüfung den
Server beenden. `node --test tests/snackbar.mjs` prüft Timer, Fokus, Warteschlange,
Dialoge und die Benachrichtigung bei Blog-Aktionen.

```sh
composer install
composer validate
composer check-platform-reqs
```

PHP ist mit `^8.4` als Basisanforderung angegeben; die tatsächlich notwendigen
Versionen und Erweiterungen ergeben sich zusätzlich aus den gesperrten Paketen.
Die Erstinstallation wurde mit PHP 8.5 durchgeführt.

## Statische Analyse

```sh
composer analyse
```

PHPStan 2 prüft mit Level 5 und PHP 8.4 als Zielversion. Die versionierte
`phpstan.neon.dist` erfasst `src/`, `config/`, `migrations/`, `bin/`, `tools/`
sowie Bootstrap und öffentliche PHP-Einstiegspunkte. Vendor-Dateien, Beispiel-
und Starterprojekte, Tests und dynamisch versorgte PHP-Templates sind nicht Teil
dieser Analyse. Die ausführbaren Tests bleiben zusätzlich erforderlich.

Die Doctrine-Erweiterung prüft Entitäten, Relations-Typen und DQL/QueryBuilder.
`tools/phpstan-doctrine.php` stellt ausschließlich Metadaten bereit; eine feste
Plattformversion verhindert Datenbankerkennung. Es werden weder Zugangsdaten
noch Anwendungs-Bootstrap, Sessions oder Migrationen geladen. Eine laufende
Datenbank oder `.env` ist für die Analyse nicht erforderlich.

Der Cache liegt im bereits ignorierten `var/phpstan/`. Es gibt keine Baseline
und keine unterdrückten Bestandsfehler. Neue Meldungen beheben, nicht pauschal
ausblenden. Composer installiert das Werkzeug nur als Entwicklungsabhängigkeit;
Produktivinstallationen verwenden `composer install --no-dev`.

Dokumentation: [PHPStan-Konfiguration](https://phpstan.org/config-reference)
und [Doctrine-Erweiterung](https://github.com/phpstan/phpstan-doctrine).

## Pakete und Autoloading

- `slim/slim`: HTTP-Framework.
- `slim/psr7`: PSR-7-Nachrichten und Request-Erstellung für Slim.
- `doctrine/orm`: ORM einschließlich transitiver Doctrine-DBAL-Abhängigkeit.
- `doctrine/migrations`: Schemaänderungen für die MySQL-Datenbank.
- `league/container`: PSR-11-DI mit ausdrücklich registrierten Abhängigkeiten.
- `Vizyon\` wird über PSR-4 auf `src/` abgebildet; bestehende Migrationen behalten `App\Migrations`.

Die benötigten transitiven Symfony-Abhängigkeiten der Doctrine-Pakete sind
ausdrücklich genehmigt. Diese Ausnahme ersetzt nicht die Vorgabe, Anwendungscode
mit Slim, Doctrine und MVC aufzubauen.

## Lokal starten und prüfen

```sh
composer start
composer test:bootstrap
composer test:auth
composer test:groups
composer test:routing-snapshot
composer test:routing-publication
composer test:routing-publish-cli
node --test tests/Feature/Auth/navigation.mjs
node --test tests/dashboard.mjs
node --test tests/groups-ui.mjs
```

`composer start` startet den Entwicklungsserver auf `http://127.0.0.1:8080`.
`/admin` zeigt die CMS-Startseite; `/admin/login` die Anmeldung und
`/admin/register` die Registrierung. `/` ist für die Website reserviert;
ohne angebundene Website-Seiten liefert es 404. Siehe [WEBSITE-ROUTING.md](WEBSITE-ROUTING.md).
Die Startseite lädt geschützte Übersichtsdaten über `/api/v1/dashboard` nach.
Ohne Anmeldung zeigt sie einen Zugangshinweis. Die fünf Bereiche verwenden
Hash-URLs (z. B. `/admin#pages`); Bereichswechsel und Wechsel zu den Zugangsansichten
erfolgen ohne Dokument-Neuladen. Inhaltskonfiguration, Veröffentlichungen,
Popup-Kampagnen und Statistik sind angebunden.
Benutzergruppen und ihre Verwaltung sind in [AUTH.md](AUTH.md) dokumentiert.
`/health` liefert den JSON-Status der HTTP-Anwendung, keinen Datenbankcheck.
Der Smoke-Test prüft DI, Statusrouten sowie 404- und 405-Antworten ohne Server.
Der JavaScript-Test benötigt Node.js (ab Version 18) und prüft die native
AJAX-Navigation inklusive Browser-History, Unterverzeichnissen und Link-Ausnahmen.
Anmeldung, Registrierung und Abmeldung verwenden `fetch` mit JSON und CSRF-Token.
Nach erfolgreicher Anmeldung wird das Dashboard direkt mit
`location.replace` geöffnet; die Anmeldung bleibt nicht als Zwischenseite im Verlauf.
Der erste Administrator legt nach der Registrierung zunächst Sprache, Zeitzone
und Anzeigeformate fest; eine unterbrochene Einrichtung wird fortgesetzt.
Die Navigation innerhalb des Dashboards bleibt AJAX-basiert.
Wechsel zwischen den Zugangsansichten laden den Session-Status per Fetch nach,
aktualisieren DOM und URL über die History-API und laden das Dokument nicht neu.
Während laufender Anfragen wird die zuletzt gewählte Ansicht vorgemerkt;
Mutationen werden nicht durch Navigation abgebrochen oder doppelt gestartet.
Für lokale Fehlerdetails: `APP_ENV=development composer start`; ohne `APP_ENV` oder mit
einem anderen Wert gilt Produktion, und Details sind deaktiviert. Die projektlokale `.env` wird automatisch geladen;
bereits gesetzte Prozessvariablen haben Vorrang.

## Einstiegspunkte und Apache

Die öffentliche `/robots.txt` und deren Administrationsdialog unter „Allgemein“
sind in [ROBOTS.md](ROBOTS.md) beschrieben. `composer test:robots` prüft Routen,
Validierung, Rechte, CSRF und die additive Datenbankmigration.

- `public/index.php`: Frontcontroller; lädt Bootstrap und startet Slim.
- `bootstrap.php`: Composer-Autoloading, DI, App, Routen und Middleware.
- `config/container.php`: gemeinsame Dienste und Einbindung der Feature-DI.
- `src/Feature/<Feature>/dependencies.php` / `routes.php`: lokale DI und Routen.
- `src/Shared/`: gemeinsame HTTP- und Doctrine-Infrastruktur.
- `config/routes.php` / `config/middleware.php`: getrennte HTTP-Konfiguration.
- `config/settings.php`: `APP_ENV` und optional `APP_BASE_PATH` (z. B. `/cms`).
- `public/router.php`: Asset- und Anwendungsrouting für den PHP-Entwicklungsserver.

Apache muss `public/` als DocumentRoot verwenden. `mod_rewrite` sowie
`AllowOverride FileInfo Options` müssen aktiviert sein. `public/.htaccess`
leitet Anwendungs-URLs unter Erhalt der Query-Parameter an `index.php` weiter;
existierende Dateien werden direkt ausgeliefert. Verzeichnislisten, MultiViews
und Zugriffe auf versteckte Dateien sind deaktiviert. Der Projektordner selbst
darf nicht als DocumentRoot verwendet werden.

Der Core ist als private Composer-Bibliothek vorbereitet. Die Starter-Vorlage
[`Arif043/vizyon-starter`](https://github.com/Arif043/vizyon-starter) trennt
Website-Dateien von Core und Laufzeitdaten; siehe [PRIVATE-PACKAGE.md](PRIVATE-PACKAGE.md).
Das angemeldete Dashboard erzeugt und synchronisiert `var/website/routing.json`
automatisch, auch nach Änderungen an Seitenpfaden. Website-Routing liest die
Datei ohne DB-Zugriff; CMS-Sprachänderungen veröffentlichen sie sofort.
`composer routing:publish` ist lediglich ein optionales Reparaturwerkzeug.

Slim verarbeitet JSON-/Formularbodies und gibt Routingfehler als JSON aus.
Die Fehler-Middleware wird zuletzt hinzugefügt, damit sie Routing und
Body-Parsing umschließt. Erwartete Auth-Fehler verwenden bereits `error.code`
und `error.message`; allgemeine Routingfehler verwenden weiterhin Slims Format.

MySQL wird über `DATABASE_WRITE_URL` konfiguriert und bei Bedarf durch Doctrine ORM
verbunden. Schemaänderungen laufen mit `composer migrate`. Einrichtung und
Auth-Endpunkte sind in [AUTH.md](AUTH.md) dokumentiert.
Reine Lesezugriffe laufen über geschützte Read-only-Sitzungen;
`DATABASE_READ_URL` erlaubt zusätzlich einen SELECT-only-Benutzer. Website-Code
verwendet ausschließlich die [CMS-Lese-API](CMS-READ-API.md).

## Lokale Testserver

Einige Tests brauchen eine echte MariaDB/MySQL-Datenbank und einen SMTP-Server.
Lokal genügen MariaDB aus Homebrew und [Mailpit](https://mailpit.axllent.org)
als Test-Postfach, das jede E-Mail annimmt und nichts weiterleitet:

```bash
brew install mariadb mailpit && brew services start mariadb && brew services start mailpit
mariadb -u root -e "CREATE DATABASE vizyon_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  CREATE USER 'vizyon_test'@'127.0.0.1' IDENTIFIED BY '<passwort>';
  GRANT ALL PRIVILEGES ON vizyon_test.* TO 'vizyon_test'@'127.0.0.1';
  SET GLOBAL max_allowed_packet = 67108864;"
```

`max_allowed_packet` muss mindestens 64 MiB betragen (Standard bei MySQL 8), sonst
scheitert `table-prefix-mariadb.php` an langen Texten. Die Zugangsdaten stehen in
einer nicht versionierten `.env.test`:

```
TEST_DATABASE_URL=mysql://vizyon_test:<passwort>@127.0.0.1:3306/vizyon_test
DATABASE_WRITE_URL=mysql://vizyon_test:<passwort>@127.0.0.1:3306/vizyon_test
TEST_SMTP_HOST=127.0.0.1
TEST_SMTP_PORT=1025
VIZYON_STARTER=/pfad/zu/vizyon-starter
```

Mit `set -a; source .env.test; set +a` geladen laufen `auth-race.php`,
`appointment-booking-race.php`, `table-prefix-mariadb.php`, `read-access.php`, `auth.php` und
`composer test:mail-integration` gegen die echten Server. Der Mail-Test verschickt
über Mailpit und prüft die angekommene E-Mail über dessen API; das Postfach ist unter
http://127.0.0.1:8025 einsehbar. `auth.php` verlangt eine leere Datenbank; vor einem
erneuten Lauf `vizyon_test` löschen und neu anlegen.

Erinnerungen und Anonymisierung der Termine laufen in `vendor/bin/vizyon mail:send`.
Lokal einmal von Hand aufrufen oder per Cron jede Minute; die Ausgabe nennt je Lauf
die Zahl der Erinnerungen und anonymisierten Buchungen. `composer
test:appointment-reminders` prüft beides mit einer gestellten Uhr.

Kalender-Abos (`composer test:appointment-feeds`) brauchen `WEBSITE_ORIGIN`. Google
Calendar kann `localhost` nicht abrufen; lokal die Adresse mit `curl` prüfen und für
einen echten Abo-Test eine öffentlich erreichbare Installation nutzen.

## Noch nicht eingerichtet

Eine tatsächliche Entwicklungsdatenbank samt Zugangsdaten muss noch bereitgestellt
werden. Views verwenden raw PHP unter `templates/<feature>/`; Ausgabe wird
über einen gemeinsamen Renderer escaped. PHPUnit und ein PSR-6-Cache sind noch nicht eingerichtet.
Die vorhandenen ausführbaren Tests benötigen kein zusätzliches Testframework.

Die Composer-Lizenz ist `proprietary`; Release-Prüfung und Betrieb: [RELEASE.md](RELEASE.md).
