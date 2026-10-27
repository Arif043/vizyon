# Release und Wiederherstellung

## Version 2.3.0

`VERSION` definiert `2.3.0`. Der Build erzeugt ein lokales Release-Archiv, kein
veröffentlichtes Git-Tag und keinen Remote-Release. Der Core bleibt
privat. Neue Features und aktuelle Grenzen stehen in `CHANGELOG.md`.
Neu: Nutzer können ihr eigenes Passwort ändern; Administratoren können alle
Nutzerpasswörter zurücksetzen. Andere Sitzungen und API-Tokens werden atomar
widerrufen. Bei erkannter abgelaufener oder widerrufener Dashboard-Sitzung öffnet
sich direkt die Anmeldung. Siehe [PASSWORD-CHANGE.md](PASSWORD-CHANGE.md).
Konfigurierte Textfelder erlauben weiterhin bis zu 500.000 Unicode-Zeichen;
ohne `validation.maxLength` gelten 10.000. Inhalts-Payloads sind auf 8 MiB begrenzt.
Für große Textfelder bei MariaDB/MySQL `max_allowed_packet` auf mindestens
64 MiB (`67108864`) einstellen; PHP-/Webserver-Anfragelimits ebenfalls beachten.
Die Komfortmethoden und Array-API bleiben kompatibel. Der aktuelle Starter verlangt `^2.3.0`;
keine zusätzliche Schema-Migration gegenüber 2.1.

Der Bildeditor bündelt Zod 4.6.7 statt der verwundbaren transitiven 3.x-Version.
Der feste Override lässt Jimp 1.6.1 unverändert; Plugin-/Filtertests und ein
Regressionstest für übergroße Arrays prüfen die Kompatibilität. Das gebündelte
Worker-Asset wurde neu gebaut. Details in [IMAGE-EDITOR.md](IMAGE-EDITOR.md).

```sh
composer install --no-interaction
npm ci
npm run build:css
composer release:check
composer release:build
composer release:verify
```

Die Prüfung führt PHPStan, sämtliche isolierten PHP-Tests, JavaScript-Tests,
Manifestprüfung, Aktualitätsprüfung der kompilierten CSS-Dateien und beide
Dependency-Audits aus. Der Release-Build baut CSS mit Lightning CSS vor der
Archivierung neu; Website-Installationen benötigen dafür kein Node.js.
Protokolle liegen geschützt in
`var/release-checks/`. MariaDB-Präfixmigrationen und der parallele First-Admin-Test
laufen separat in `.github/workflows/release-checks.yml`, gegen eine Wegwerf-
Datenbank. Die Workflow-Actions sind auf geprüfte Commit-IDs festgelegt.
Die Workflow-Datei ist vorbereitet; ihr Remote-Lauf erfolgt nach dem Push.

Der Build erzeugt `var/releases/vizyon-core-2.3.0.zip` und `.zip.sha256`.
Der Archivinhalt wird auf erforderliche Core-Dateien und gebündelte Editor-
Bibliotheken sowie auf ausgeschlossene Geheimnisse/Entwicklungsdaten geprüft.
Vorhandene Archive werden nicht überschrieben. `starter/` bleibt eine separate
Entwicklungsvorlage; für Kundenprojekte den Core aus einem privaten VCS-Tag oder
einem privaten Composer-Repository beziehen. Ein Tag erst nach bestandenen
Prüfungen bewusst erstellen und veröffentlichen; diese Befehle tun das nicht.
Die lokale Archivinstallation wird mit einem temporären Composer-Repository
geprüft. Nach Veröffentlichung von `v2.3.0` zusätzlich
`composer release:verify -- --github` für den echten privaten Download ausführen.
Das separate Starter-Repository erst danach pushen, damit seine Mindestversion
bereits installierbar ist. Beide lokalen Vorlagen müssen vorher übereinstimmen.

## Installation

PHP 8.4, PDO MySQL, GD mit WebP, Fileinfo und Sessions sind erforderlich.
Videoverarbeitung benötigt lokale `ffmpeg`- und `ffprobe`-Programme. ZIP und Node
werden nur für die Release-Prüfung beziehungsweise den Paketbau benötigt.
DocumentRoot ist `public/`; `var/`, `.env`, Datenbank und Secrets dürfen nicht
öffentlich liegen. Für Produktionsbetrieb HTTPS und `AUTH_COOKIE_SECURE=true`.

Die projektlokale `.env` wird von HTTP, Worker, Migrationen und Recovery geladen.
Prozessvariablen haben Vorrang, auch leere Werte. Werte bleiben literal: keine
Shell- oder Variablenexpansion. Fehlende `.env` ist bei Prozesskonfiguration
zulässig. Verzeichnisse und Tabellenpräfix werden nicht daraus konfiguriert.
Der erste Administrator wählt das Präfix im CMS; erst dann werden Tabellen
angelegt. Eine zusätzliche Read-only-Verbindung ist empfohlen.
Anschließend legt er im zweiten Einrichtungsschritt Sprache, Zeitzone sowie
Datums- und Uhrzeitformat fest. Erst danach öffnet sich das Dashboard.

## Update

1. CMS-/API-Schreibzugriffe und Medienworker anhalten.
2. Vollständige Sicherung erstellen: Datenbank, `.env`, `config/`, Website-Code,
   `composer.json`/`composer.lock` und **gesamtes** `var/`. Das umfasst Medien,
   Pepper, Tabellenpräfix und Routingdatei. Zugriffsrechte `0700`/`0600` erhalten.
3. Neues Build-Verzeichnis mit festem Core-Stand und Lockdatei installieren;
   `composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction`.
   Installationseigene Konfiguration und `var/` einbinden; nichts daraus löschen.
4. `composer migrate -- --no-interaction` mit Schreibrechten ausführen und
   anschließend `composer assets`, damit auch Passwortdialog und Sitzungsbehandlung
   bereitgestellt werden. 2.3.0 enthält keine zusätzliche Migration gegenüber 2.1.0;
   der Befehl berücksichtigt gegebenenfalls ältere ausstehende Migrationen.
5. Auf das neue Build umschalten und Worker starten. Login, Live-Seite,
   direktes Speichern, Aus-/Einblenden und Medienabruf prüfen.

**Wechsel von 2.0/2.1/2.2.0/2.2.1:** Nach Backup und Veröffentlichung von 2.3.0
`composer require vizyon/core:^2.3.0 --with-all-dependencies` ausführen, die neue
Lockdatei versionieren und die Website prüfen. Bestehende Templates funktionieren
weiter; Komfortmethoden können schrittweise übernommen werden.

**Wechsel von 1.x:** Derselbe Befehl installiert den direkten Speicherablauf.
Ab 2.0 veröffentlicht Speichern unmittelbar. Fremdsysteme
dürfen Save-/Create-Endpunkte nicht mehr als privaten Entwurfsspeicher verwenden.
Bestehende unveröffentlichte Änderungen werden nicht pauschal veröffentlicht.
Tabellenpräfixe, Daten und Secrets bleiben erhalten. Details: [DIRECT-SAVE.md](DIRECT-SAVE.md).

## Backup und Restore

Während der Sicherung dürfen CMS und Worker nichts schreiben. MariaDB-Zugangsdaten
über eine private Client-Konfigurationsdatei bereitstellen, nicht als Passwort-
Argument. Beispiel für eine eigene Datenbank und ein bereits angelegtes Backup-Ziel:

```sh
umask 077
mariadb-dump --defaults-extra-file=/private/vizyon-db.cnf --single-transaction --quick vizyon > /private/backup/database.sql
tar -C /srv/website -czf /private/backup/site.tar.gz .env config var composer.json composer.lock templates public
```

Zusätzlich das verwendete Website-/Core-Build archivieren. Bei geteilter Datenbank
das Backup niemals über die gemeinsame aktive Datenbank zurückspielen: in eine
neue leere Restore-Datenbank importieren und nur die betroffene Installation
darauf umstellen. Andere Installationen bleiben unberührt.

Restore zuerst in einem getrennten Verzeichnis und einer leeren Datenbank prüfen:
Dump importieren, **passendes** Build samt Konfiguration/privatem `var/` einsetzen,
DB-Verbindungen auf das Restore-Ziel anpassen, Besitz/Rechte wiederherstellen.
Danach Login, Pepper, Präfix, veröffentlichte Inhalte und Medienabruf prüfen.
Ein fehlender Pepper wird nicht ersetzt. Erst nach Prüfung auf das Restore-Ziel
umschalten. Das Original und das Backup bis zur Abnahme erhalten.

Rollback: vorheriges Build **und** dessen vollständige Vor-Update-Sicherung
wiederherstellen. Keine destruktive Down-Migration für Veröffentlichungsdaten.
`tests/release-upgrade-restore.php` prüft Upgrade vom vorherigen Migrationsstand,
wiederholte Migration, Daten-/Medien-/Pepper-/Präfix-Restore und den ursprünglichen
Schema-Stand der Rollback-Sicherung isoliert mit SQLite. Die MariaDB-Migration
wird zusätzlich separat geprüft; dies ersetzt keinen Restore-Test beim Hosting.

## Administrator-Wiederherstellung

Im Website-Projekt mit dem Betriebssystemzugang des Betreibers:

```sh
php vendor/bin/vizyon admin:recover BENUTZERNAME
```

Die verdeckte Eingabe wird wiederholt. Für Automatisierung `--password-stdin`
verwenden und das Passwort über einen geschützten Pipe-/Secret-Stream zuführen.
Keine Passwörter in Argumenten oder Shell-History. Es wird nur ein vorhandener
aktiver Administrator zurückgesetzt, keine Rolle geändert und kein Benutzer
angelegt. Normale Passwortregeln und der bestehende Installations-Pepper gelten.
Alle Sitzungen und API-Tokens dieses Kontos werden widerrufen. Das ist kein
öffentlicher Passwort-Reset-Endpunkt und funktioniert nicht ohne den Pepper.
