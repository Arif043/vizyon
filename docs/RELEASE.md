# Release und Wiederherstellung

## Version 1.8.1

`VERSION` definiert `1.8.1` (Tag `v1.8.1`). Die neue Serie startete mit `v1.0.0`.
Der Starter verlangt `^1.8.1`. 1.8.1 behält das Datum der ersten Veröffentlichung eines Beitrags
(`publishedAt`), die letzte Änderung steht in `updatedAt` und in der Sitemap ([BLOG.md](BLOG.md)); keine Migration. 1.8.0 bringt Code im Text und Codeblöcke mit Sprache in den Blog-Editor
(`<pre class="post-code">`, [BLOG.md](BLOG.md)); keine Migration. 1.7.0 gibt Downloads auf Wunsch eine eigene Seite unter
einem frei gewählten Pfad (Vorlage `website/download-page` der Website) und macht aus
Textfeldern mit `format: download` eine Auswahlliste der Dateien
([DOWNLOADS.md](DOWNLOADS.md#eigene-seite)); additive Migration `Version20261217090000`. 1.6.2 liest die Namen der Tags aus der Antwort von
Hostinger Reach richtig (Feld `value`); keine Migration. 1.6.1 liest die Zeiten von Download-Kontakten und
-Angeboten als UTC, auch wenn PHP auf dem Server in einer anderen Zeitzone läuft;
keine Migration. 1.6.0 bringt den Befehl `vizyon content:import`, der
Startinhalte aus `content/<seite>.<sprache>.json` in leere Abschnitte überträgt
([CONTENT.md](CONTENT.md#startinhalte-importieren)); keine Migration. 1.5.0 macht Betreff und Text der Termin- und
Download-Mails unter „Allgemein → E-Mail-Texte“ bearbeitbar ([MAIL-TEXTS.md](MAIL-TEXTS.md)),
duzt in den deutschen Standardtexten der Termin-Mails und zeigt den Ablauf des
Download-Links in der Zeitzone der Website. Additive Migration
`Version20261216090000`; danach die CMS-Assets neu veröffentlichen.
1.4.2 schaltet Fehlerdetails über `APP_ENV` statt
`APP_DEBUG`: nur `APP_ENV=development` zeigt sie, ohne Wert gilt Produktion.
Lokale `.env`-Dateien ersetzen `APP_DEBUG=true` durch `APP_ENV=development`;
`APP_DEBUG` hat keine Wirkung mehr. Keine Migration. 1.4.1 brachte die additive Migration
`Version20261215090000` (Anmeldung per Button beim Newsletter-Tausch), den Befehl
`vizyon content:prune` für Werte entfernter Felder, wartende Kommentare je Beitrag
und Korrekturen an Absage- und Bestätigungsseite sowie „Visuell bearbeiten“. Der
Ort einer Terminart ist nicht mehr öffentlich. 1.4.0 brachte Termine ([APPOINTMENTS.md](APPOINTMENTS.md)),
Downloads mit Newsletter-Tausch und Hostinger Reach ([DOWNLOADS.md](DOWNLOADS.md)),
die Blog-Übersicht und einen E-Mail-Ausgang über SMTP. Neue Migrationen:
`Version20261206090000` bis `Version20261214090000`. `Version20261211100000` und
`Version20261211110000` entfernen die Tabellen der früheren Termin-Zwischenstände
und sind nicht umkehrbar; Installationen von 1.3.0 hatten diese Tabellen nie.
Neue `.env`-Werte: `MAIL_SMTP_*`, `MAIL_FROM`, `MAIL_FROM_NAME`, `WEBSITE_ORIGIN`
und optional `REACH_API_TOKEN`, `REACH_PROFILE_UUID`, `REACH_TAG_UUIDS`.
`vendor/bin/vizyon mail:send` muss jede Minute per Cron laufen. Der private
Schlüssel `var/secrets/appointment-cancel-key` gehört in die Sicherung.
1.3.0 brachte Bilder im Blogtext ([BLOG.md](BLOG.md#bilder-im-beitragstext)).
Seit 1.2.2 ist die SEO-Titelvorlage
entfernt. Seit 1.2.1 erlaubt die CSP des CMS keine Inline-Styles mehr, HSTS kommt
auch hinter TLS-Proxys. Seit 1.1.0 neu sind
`/llms.txt` (additive Migration `Version20261203090000`) und „Visuell bearbeiten“
([VISUAL-EDITOR.md](VISUAL-EDITOR.md)).
Das mitgelieferte Website-Register `config/website.php` ist wieder leer.
Der ursprüngliche Build aus der früheren Serie ist dem Commit `e9d6654` zugeordnet.
Für die lokale Installation kann das neue Archiv als Paketquelle dienen.
Alle Änderungen stehen in [CHANGELOG.md](../CHANGELOG.md).

Website-Projekte können Sicherheitsheader in `config/security.php` festlegen.
Der Core erzeugt die Sitemap automatisch und stellt Templates `$dates` für
lokalisierte Datumsangaben bereit. Details stehen in der Starter-Doku,
in [GENERAL-PREFERENCES.md](GENERAL-PREFERENCES.md) und in [GENERAL-SEO.md](GENERAL-SEO.md).

Eigene Kommentar-Clients holen den CSRF-Token vor dem POST über
`GET …/comments/token` und senden das Sitzungscookie beim Abschicken mit.
Das mitgelieferte Skript nutzt den neuen Endpunkt. Siehe [COMMENTS.md](COMMENTS.md).
Dashboard und externe Blog-Clients verwenden die gemeinsame [Blog-API](BLOG-API.md).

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
`var/release-checks/`. MariaDB-Präfixmigrationen, die parallelen Tests für First-Admin und
Terminbuchung sowie der Mailversand über Mailpit laufen separat in `.github/workflows/release-checks.yml`, gegen eine Wegwerf-
Datenbank. Die Workflow-Actions sind auf geprüfte Commit-IDs festgelegt.
Der Workflow läuft bei jedem Push und holt den öffentlichen Starter dazu. Bei einer neuen
`VERSION` schlägt `package.php` dort fehl, bis der Starter sie verlangt; den Lauf danach
mit `gh run rerun <id> --failed` wiederholen.

Der Build erzeugt `var/releases/vizyon-core-1.8.1.zip` und `.zip.sha256`.
Der Archivinhalt wird auf erforderliche Core-Dateien und gebündelte Editor-
Bibliotheken sowie auf ausgeschlossene Geheimnisse/Entwicklungsdaten geprüft.
Vorhandene Archive werden nicht überschrieben. Die Starter-Vorlage liegt im separaten
Repository `Arif043/vizyon-starter`; `composer release:verify`, `test:package`
und `test:read-access` erwarten einen Checkout unter `../vizyon-starter`
(abweichend: `VIZYON_STARTER=/pfad`); für Kundenprojekte den Core aus einem privaten VCS-Tag oder
einem privaten Composer-Repository beziehen. Ein Tag erst nach bestandenen
Prüfungen bewusst erstellen und veröffentlichen; diese Befehle tun das nicht.
Die lokale Archivinstallation wird mit einem temporären Composer-Repository
geprüft. Nach Veröffentlichung prüft
`composer release:verify -- --github` den privaten Download vom Tag `v1.8.1`.
Erst nach diesem Test die neue Starter-Vorlage separat veröffentlichen.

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

E-Mails (Terminbestätigungen) gehen über SMTP aus `MAIL_SMTP_*` und `MAIL_FROM`
in der `.env`. Für Wiederholungen und Erinnerungen jede Minute per Cron
`vendor/bin/vizyon mail:send` im Website-Projekt ausführen (im Core-Checkout
`composer mail:send`); `--status` zeigt die Warteschlange. Ohne SMTP-Host bleiben
E-Mails in der Warteschlange, bis er eingetragen ist.

## Update

1. CMS-/API-Schreibzugriffe und Medienworker anhalten.
2. Vollständige Sicherung erstellen: Datenbank, `.env`, `config/`, Website-Code,
   `composer.json`/`composer.lock` und **gesamtes** `var/`. Das umfasst Medien,
   Pepper, Tabellenpräfix und Routingdatei. Zugriffsrechte `0700`/`0600` erhalten.
3. Neues Build-Verzeichnis mit festem Core-Stand und Lockdatei installieren;
   `composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction`.
   Installationseigene Konfiguration und `var/` einbinden; nichts daraus löschen.
4. `composer migrate -- --no-interaction` mit Schreibrechten ausführen und
   anschließend `composer assets`, damit die aktualisierten Browser-Module
   bereitgestellt werden. 1.4.0 bringt die Migrationen für E-Mail-Ausgang,
   Termine und Downloads, 1.4.1 die additive `Version20261215090000`;
   wer von 1.0.0 kommt, erhält zusätzlich die additive
   Migration `Version20261203090000` für `/llms.txt`.
   Der Befehl berücksichtigt gegebenenfalls ältere ausstehende Migrationen.
5. Auf das neue Build umschalten und Worker starten. Login, Live-Seite,
   direktes Speichern, Aus-/Einblenden und Medienabruf prüfen.

**Wechsel von der bisherigen Serie:** Nach Backup zuerst die Paketquelle auf
den neuen Build umstellen. Dann `composer require vizyon/core:^1.8.1 --with-all-dependencies`
ausführen, die neue Lockdatei versionieren und die Website prüfen.
Externe Blog-Clients vor dem Umschalten auf die gemeinsame API umstellen.
Beim Wechsel vom historischen 1.0.0 berücksichtigen, dass Speichern im neuen
Build direkt veröffentlicht. Daten, Tabellenpräfixe und Secrets bleiben erhalten.
Details stehen in [DIRECT-SAVE.md](DIRECT-SAVE.md) und [BLOG-API.md](BLOG-API.md).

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
