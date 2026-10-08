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
- `App\` wird über PSR-4 auf `src/` abgebildet.

Die zwingenden transitiven Symfony-Abhängigkeiten von Doctrine ORM sind
ausdrücklich genehmigt. Diese Ausnahme ersetzt nicht die Vorgabe, Anwendungscode
mit Slim, Doctrine und MVC aufzubauen.

## Noch nicht eingerichtet

Ein HTTP-Einstiegspunkt, DI-Container, Datenbankverbindung und Testframework
sind noch nicht implementiert. Doctrine ist installiert, aber noch nicht mit
einer Datenbank verbunden. Datenbank und Template-Engine bleiben offene
Entscheidungen. Doctrine Migrations und ein PSR-6-Cache werden bei der
entsprechenden Einrichtung gesondert ergänzt.

Die Lizenz des Projekts ist noch nicht festgelegt; Composer weist darauf hin.
