# PHP-Entwicklung

## Installation

Das Projekt verwendet Composer. `composer.json` definiert die Abhängigkeiten,
`composer.lock` fixiert die installierten Versionen und wird mit versioniert.
`vendor/` wird nicht eingecheckt.

```sh
composer install
composer validate
composer check-platform-reqs
```

PHP ist mit `^8.1` als Basisanforderung angegeben; die tatsächlich notwendigen
Versionen und Erweiterungen ergeben sich zusätzlich aus den gesperrten Paketen.
Die Erstinstallation wurde mit PHP 8.5 durchgeführt.

## Pakete und Autoloading

- `slim/slim`: HTTP-Framework.
- `slim/psr7`: PSR-7-Nachrichten und Request-Erstellung für Slim.
- `doctrine/orm`: ORM einschließlich transitiver Doctrine-DBAL-Abhängigkeit.
- `league/container`: PSR-11-DI mit ausdrücklich registrierten Abhängigkeiten.
- `App\` wird über PSR-4 auf `src/` abgebildet.

Die zwingenden transitiven Symfony-Abhängigkeiten von Doctrine ORM sind
ausdrücklich genehmigt. Diese Ausnahme ersetzt nicht die Vorgabe, Anwendungscode
mit Slim, Doctrine und MVC aufzubauen.

## Lokal starten und prüfen

```sh
composer start
composer test:bootstrap
```

`composer start` startet den Entwicklungsserver auf `http://127.0.0.1:8080`.
`/` und `/health` liefern den JSON-Status der HTTP-Anwendung, keinen Datenbankcheck.
Der Smoke-Test prüft DI, Statusrouten sowie 404- und 405-Antworten ohne Server.
Für lokale Fehlerdetails: `APP_DEBUG=true composer start`; standardmäßig sind
Details deaktiviert. Umgebungsvariablen werden direkt gelesen; `.env`-Dateien
werden derzeit nicht automatisch geladen.

## Einstiegspunkte und Apache

- `public/index.php`: Frontcontroller; lädt Bootstrap und startet Slim.
- `bootstrap.php`: Composer-Autoloading, DI, App, Routen und Middleware.
- `config/container.php`: gemeinsame Dienste und Constructor-Injection.
- `config/routes.php` / `config/middleware.php`: getrennte HTTP-Konfiguration.
- `config/settings.php`: `APP_DEBUG` und optional `APP_BASE_PATH` (z. B. `/cms`).
- `public/router.php`: Asset- und Anwendungsrouting für den PHP-Entwicklungsserver.

Apache muss `public/` als DocumentRoot verwenden. `mod_rewrite` sowie
`AllowOverride FileInfo Options` müssen aktiviert sein. `public/.htaccess`
leitet Anwendungs-URLs unter Erhalt der Query-Parameter an `index.php` weiter;
existierende Dateien werden direkt ausgeliefert. Verzeichnislisten, MultiViews
und Zugriffe auf versteckte Dateien sind deaktiviert. Der Projektordner selbst
darf nicht als DocumentRoot verwendet werden.

Slim verarbeitet JSON-/Formularbodies und gibt Routingfehler als JSON aus.
Die Fehler-Middleware wird zuletzt hinzugefügt, damit sie Routing und
Body-Parsing umschließt. Das fachliche API-Fehlerformat aus `API.md` bleibt
ein geplanter Vertrag und ist noch nicht implementiert.

## Noch nicht eingerichtet

Eine Datenbankverbindung und ein Testframework sind noch nicht implementiert.
Doctrine ist installiert, aber noch nicht mit
einer Datenbank verbunden. Datenbank und Template-Engine bleiben offene
Entscheidungen. Doctrine Migrations und ein PSR-6-Cache werden bei der
entsprechenden Einrichtung gesondert ergänzt.

Die Lizenz des Projekts ist noch nicht festgelegt; Composer weist darauf hin.
