# Privater Vizyon-Core und Website-Projekte

## Aufteilung

Dieses Repository ist die Composer-Bibliothek `vizyon/core`, mit Namespace
`Vizyon\` und deklarierter proprietärer Lizenz. Es wird **nicht** auf dem
öffentlichen Packagist veröffentlicht. Ein privates Git-Repository begrenzt
den Download auf berechtigte Entwickler und Build-Systeme. Der Starter verwendet
das vorhandene Core-Remote `https://github.com/Arif043/vizyon.git`.
Vor der ersten Remote-Installation Repository-Sichtbarkeit und Zugang prüfen.
Die neue Serie beginnt mit `1.0.0` am Git-Tag `v1.0.0`. Wer vom
ursprünglichen Stand mit derselben Versionsnummer wechselt, muss in der
Lockdatei auch die Commit-Referenz prüfen. Build und Upgrade sind in
[RELEASE.md](RELEASE.md) beschrieben.

Der Core enthält Features, CMS-Views, Assets und Doctrine-Migrationen.
Das Website-Projekt besitzt Frontcontroller, `config/website.php`,
`templates/website/`, eigenen Anwendungscode unter `Website\`, Datenbank und
`var/`. Core-Dateien unter `vendor/vizyon/core/` werden nicht direkt verändert.
Bestehende Migrationen behalten ausdrücklich `App\Migrations` als Namen,
damit Doctrine bereits ausgeführte Migrationen nicht erneut ausführt.

## Starter

Die Vorlage liegt im eigenen GitHub-Template-Repository
[`Arif043/vizyon-starter`](https://github.com/Arif043/vizyon-starter).
Neue Website über „Use this template“ anlegen oder das Repository klonen.
Die Core-Prüfungen (`test:package`, `test:read-access`, `release:verify`)
lesen einen Checkout unter `../vizyon-starter` oder unter `VIZYON_STARTER`. Composer kann den Core aus dem privaten Repository beziehen.
Für eine Installation aus dem ZIP das Archiv entpacken und vor
`composer install` den Pfad konfigurieren. Im neuen Website-Ordner:

```sh
composer config --json repositories.vizyon-local '{"type":"path","url":"/absoluter/pfad/zum/entpackten/core","options":{"symlink":false,"versions":{"vizyon/core":"1.6.0"}}}'
composer install
cp .env.example .env
# Eigene DB-Zugänge und WEBSITE_ORIGIN in .env konfigurieren.
AUTH_COOKIE_SECURE=false composer start
```

Website-Seiten sind zunächst leer; `/admin` funktioniert, `/` liefert 404.
Der Starter ist kein weiteres Kundenprojekt und gehört nicht ins Core-Release.

## Privates Repository einbinden

Sobald die neue Serie in der gewählten privaten Paketquelle verfügbar ist:

```json
{
  "repositories": [
    { "type": "vcs", "url": "https://github.com/Arif043/vizyon.git" }
  ],
  "require": { "vizyon/core": "^1.6.0" }
}
```

Composer-Authentifizierung separat einrichten: GitHub-Token mit Lesezugriff
global in Composer oder über `COMPOSER_AUTH` im Build bereitstellen.
Die GitHub-CLI-Anmeldung ersetzt diese Konfiguration nicht. Keine Tokens in
Manifest oder Git. Alternativ ist ein berechtigter Git-/SSH-Zugang möglich.
Versionswechsel erfolgen bewusst im Website-Projekt mit
`composer update vizyon/core --with-dependencies`; dessen `composer.lock`
wird eingecheckt. Builds verwenden `composer install`, nicht ungeprüfte Updates.
Das konkrete Website-Projekt versioniert seine eigene Lockdatei.
Für den Wechsel von der bisherigen Serie zuerst die neue Paketquelle
einrichten und dann `composer require vizyon/core:^1.6.0 --with-all-dependencies`
ausführen. Vorher Backup und Integrationen prüfen. Eigene Blog-Clients
verwenden die [gemeinsame Blog-API](BLOG-API.md). Eigene Gastkommentar-Clients
benötigen den [separaten CSRF-Abruf](COMMENTS.md).
Danach stehen `$content` und `$postContent` automatisch in Website-Templates
bereit. Details zu den Komfortmethoden: [CONTENT-API.md](CONTENT-API.md).

## Build und Deployment

```sh
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
composer assets
```

Die Root-Scripts des Website-Projekts veröffentlichen Assets bereits nach
Installation/Update; bei `--no-scripts` anschließend `composer assets` ausführen.
Composer führt Scripts aus Abhängigkeiten nicht automatisch aus, deshalb stehen
die Hooks im Website-Projekt. Keine Composer-Plugins erforderlich.

Der Asset-Befehl aktualisiert ausschließlich `public/assets/vizyon/`, ohne
Website-Assets oder Medien zu überschreiben. Dieses Verzeichnis gehört dem Core;
eigene Frontend-Assets liegen außerhalb. Symlink-Ziele werden abgewiesen.
Alte, im neuen Release entfallene Dateien werden nicht automatisch gelöscht;
für Deployments ein frisches Build-Verzeichnis verwenden.

Die fertige Anwendung einschließlich `vendor/` und veröffentlichter Assets
wird deployt. DocumentRoot ist ausschließlich `public/`. Laufzeitvariablen
werden aus der projektlokalen `.env` geladen; Prozessvariablen haben Vorrang.
Es werden keine Elternverzeichnisse oder Core-`.env`-Dateien eingelesen.
Pro Website ein eigenes Tabellenpräfix oder eine eigene Datenbank; Medien/`var/` bei Updates
erhalten. Migrationen nach Backup gezielt mit `composer migrate` ausführen.
Nach Einrichtung bzw. Pfad-/Config-Änderungen das angemeldete CMS öffnen:
Das Dashboard veröffentlicht Routing automatisch; der Website-Router liest nur
die lokale Datei. `composer routing:publish` ist für Deployments ohne CMS-Aufruf
optional. Details: [ROUTING-SNAPSHOT.md](ROUTING-SNAPSHOT.md).
Der Medienworker startet über `composer media:worker` oder
`php vendor/bin/vizyon media:worker --once`.

SSH-Keys/Tokens gehören in geschützte Build-Secrets, nicht in Manifest, Git,
Webspace oder Build-Artefakt. `auth.json` und echte `.env`-Dateien sind ignoriert;
dies schützt nicht vor bereits eingecheckten Geheimnissen. Deployments brauchen
keine Repository-Zugangsdaten, solange dort kein Composer-Download erfolgt.
Privater Zugriff verhindert keinen Zugriff auf ausgelieferten PHP-Code durch
Personen mit Dateizugriff auf den Webspace.

## Prüfung

`composer test:package` prüft separate Projekte, Storage, Template-Zuständigkeit
und sichere Asset-Veröffentlichung; `composer test:package-cli` prüft die
Argumentweiterleitung an Doctrine. Die bisherigen Feature-Tests bleiben gültig.
Nach Veröffentlichung des Tags prüft `composer release:verify -- --github`
die unveränderte Starter-Konfiguration mit der echten privaten Paketquelle,
Versionsvergleich, Assets und vollständiger Ersteinrichtung in einem temporären
Website-Projekt. Dafür ist ein Composer-Zugang zum Core erforderlich.
[Composer: private Repositories](https://getcomposer.org/doc/05-repositories.md#using-private-repositories),
[Authentifizierung](https://getcomposer.org/doc/articles/authentication-for-private-packages.md)
und [Scripts](https://getcomposer.org/doc/articles/scripts.md) beschreiben die Grundlage.
