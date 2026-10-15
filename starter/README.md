# Vizyon-Website-Starter

Dieses Projekt enthält ausschließlich die Website-spezifischen Dateien.
Der private Vizyon-Core wird über Composer eingebunden.

Innerhalb des Core-Repositorys:

```sh
composer install
AUTH_COOKIE_SECURE=false composer start
```

Die lokale Repository-URL `..` mit Symlink ist nur für Entwicklung. Für ein
eigenständiges Projekt ersetzen: zunächst durch den tatsächlichen Core-Pfad,
später durch die private Git-URL und eine veröffentlichte Release-Version.
Dann eine eigene `composer.lock` erstellen und versionieren.

`/admin` öffnet das CMS, `/admin/login` die Anmeldung. Website-Seiten werden
in `config/website.php` mit Templates unter `templates/website/` angebunden.
Ohne Seiten ist `/` absichtlich 404. Eigene PHP-Klassen nutzen `Website\`.

`config/cms.json` definiert separat den CMS-Seitenkatalog unter „Inhalt“ und
ist zunächst leer. Titel-/SEO-Entwürfe werden sprachabhängig in der Datenbank
gespeichert, aber noch nicht veröffentlicht. Details im Core unter `docs/CONTENT.md`.

`composer assets` veröffentlicht CMS-Assets nach `public/assets/vizyon`.
`composer migrate` führt Doctrine-Migrationen für die konfigurierte Datenbank
aus; `composer media:worker` startet den Medienworker. Vor Migrationen Backup
erstellen. Keine Zugangsdaten in Git; `.env.example` ist nur eine Vorlage und
wird nicht automatisch geladen.
Das angemeldete Dashboard erzeugt und aktualisiert `var/website/routing.json`
automatisch, auch nach Änderungen der Seitenpfade. Sprachänderungen im CMS
veröffentlichen sie sofort; das Frontend liest sie ohne Routing-Abfragen an die DB.
`composer routing:publish` bleibt ein optionales Entwickler-/Reparaturwerkzeug.

Deployment: frischer Build inklusive `vendor/`, ohne Repository-Zugangsdaten
oder Entwicklungssymlinks. DocumentRoot auf `public/` setzen, Laufzeitvariablen
und eine eigene Datenbank konfigurieren; Medien und `var/` dauerhaft erhalten.
Vollständige Anleitung im Core unter `docs/PRIVATE-PACKAGE.md`.

Für die Website-Statistik das Core-Partial `templates/website/statistics.php`
einmal im eigenen Website-Template einbinden. Es misst erst nach Zustimmung;
ein vorhandener Consent-Manager kann angebunden werden. Integration und
Kennzahl-Definitionen stehen im Core unter `docs/STATISTICS.md`.
