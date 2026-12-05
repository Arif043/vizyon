# Vizyon-Website-Starter

Dieses Projekt enthält ausschließlich die Website-spezifischen Dateien.
Der private Vizyon-Core wird über Composer eingebunden.

## Neues Website-Projekt

Diese Vorlage erwartet den Core der neuen Serie ab `1.2.2`. Composer bezieht
ihn vom privaten Core-Repository, beginnend beim Tag `v1.0.0`.
Für eine lokale Installation kann das neue Core-ZIP als Paketquelle dienen.

Die Starter-Dateien in das neue Website-Projekt kopieren. Eine eigene
`composer.lock` erzeugen und versionieren. `vendor/`, `var/` und `.env`
gehören zur jeweiligen Installation.

## Core-Paketquelle einrichten

Für eine Installation aus dem ZIP im Website-Projekt den absoluten Pfad
zum entpackten Core eintragen:

```sh
composer config --json repositories.vizyon-local '{"type":"path","url":"/absoluter/pfad/zum/entpackten/core","options":{"symlink":false,"versions":{"vizyon/core":"1.2.2"}}}'
```

Für den regulären Download über HTTPS einen GitHub-Token mit Leserechten auf das Core-Repository über
Composers globale Authentifizierung oder als CI-Secret `COMPOSER_AUTH`
bereitstellen. Ein Fine-grained Token benötigt Zugriff auf das Repository
und `Contents: read`. Niemals Tokens in `composer.json`, Git oder Befehle mit
Klartext-Token eintragen. Alternativ einen berechtigten SSH-Zugang verwenden
und die Repository-URL auf `git@github.com:Arif043/vizyon.git` umstellen.

Die Anmeldung bei `gh` allein konfiguriert noch keinen Composer-API-Token.

## Installieren und starten

```sh
composer install
cp .env.example .env
```

In `.env` eigene Schreib-/Read-only-DB-Zugänge und `WEBSITE_ORIGIN` setzen.
Für lokalen HTTP-Betrieb:

```sh
AUTH_COOKIE_SECURE=false composer start
```

`http://127.0.0.1:8080/admin/register` öffnen, Administrator und Tabellenpräfix
anlegen und anschließend Sprache, Zeitzone und Anzeigeformate wählen.
Vorher keine Migration starten. Eine eigene `composer.lock` versionieren.

Composer installiert den Core nach `vendor/vizyon/core/` und
veröffentlicht die CMS-Assets automatisch. Der neue Build `1.0.0` enthält
konfigurierbare Website-Sicherheitsheader, die automatische Sitemap und die
Datumsformatierung.
Die Lockdatei hält die tatsächlich installierte Version und Paketquelle fest.
Updates bewusst mit
`composer update vizyon/core --with-dependencies` durchführen.
Produktions-Builds verwenden `composer install --no-dev --prefer-dist --optimize-autoloader`.
Ein fertiges Deployment inklusive `vendor/` benötigt keine GitHub-Zugangsdaten.

`/admin` öffnet das CMS, `/admin/login` die Anmeldung. Website-Seiten werden
in `config/website.php` mit Templates unter `templates/website/` angebunden.
Ohne Seiten ist `/` absichtlich 404. Eigene PHP-Klassen nutzen `Website\`.

`config/cms.json` definiert separat den CMS-Seitenkatalog unter „Inhalt“ und
ist zunächst leer. Inhalte werden sprachabhängig in der Datenbank gespeichert.
Gespeicherte Änderungen sind sofort auf der Website sichtbar.
Details im jeweils installierten Core unter `docs/CONTENT.md`.

## Große Textfelder

Textfelder können über `"validation": { "maxLength": 500000 }` bis zu 500.000
Unicode-Zeichen erlauben; für mehrzeilige Eingaben zusätzlich `"multiline": true`
setzen. Ohne eigene Regel gilt weiterhin ein Limit von 10.000 Zeichen.
Kleinere konfigurierte Limits bleiben erhalten. Der feste Blog-Editor behält
sein eigenes Limit von 100.000 Zeichen.

Inhalts-Payloads sind auf 8 MiB JSON begrenzt. Für große Texte bei MariaDB/MySQL
`max_allowed_packet` auf mindestens 64 MiB (`67108864`) einstellen und PHP-/
Webserver-Anfragelimits beachten. Das ist eine Servereinstellung, keine `.env`-
Variable; Vizyon verändert sie nicht automatisch. Keine zusätzliche Migration
gegenüber 2.2.0 erforderlich. Details im Core unter `docs/CONFIGURATION.md`.

## Inhalte im Website-Template lesen

Ab 2.1 stellt der Core automatisch `$content` und `$postContent` bereit.
Eine eigene Adapterklasse wie `Website\Content\ContentSource` ist nicht nötig:

```php
$headline = $content->text('hero', 'headline') ?? 'Willkommen';
$picture = $content->image('hero', 'image'); // src, alt und optionale mobile-Variante
$gallery = $content->images('gallery', 'pictures');
$phone = $content->generalText('contact', 'phone');
$link = $content->generalLink('contact', 'phone_link');

foreach ($content->containers('offer', 'services') as $service) {
    $name = $service->text('name');
    $note = $service->text('details', 'note'); // verschachtelter Container
}

$author = $postContent->text('author'); // konfigurierte Blog-Elemente
```

Die Keys müssen zu `config/cms.json` passen; die Vorlage bleibt bewusst leer.
Texte und Attribute im HTML über `$escape(...)` ausgeben. Fehlende Werte liefern
`null`, Listen `[]`; eigene Fallbacks verbleiben in der Website.
Auch `number()`, `date()`, `video()`, `container()` und `general()` sind verfügbar.
Die bisherigen Arrays `$sections`, `$media`, `$generalContent` und `$blogPost`
bleiben unverändert. Die Ansichten benötigen keine zusätzlichen DB-Abfragen.
Eigene Services lesen weiterhin über `Vizyon\Api\CmsReader` und verwenden
`Vizyon\Api\Content::fromPage(...)` beziehungsweise `Content::fromElements(...)`.
Kein direkter Datenbankzugriff und kein API-Token im Website-Template.
Vollständige Beispiele, Rückgabeformate und Mobile-Medien im Core unter
`docs/CONTENT-API.md`.

## Blog-Automatisierung

Website-Templates lesen veröffentlichte Beiträge über die PHP-API. Für
externe Schreibzugriffe gilt der HTTP-Vertrag des installierten Core:

- Core-Stände mit `docs/BLOG-API.md` verwenden die gemeinsamen Endpunkte
  `/api/v1/blogs` und `/api/v1/posts` für Dashboard und externe Clients.
- Das veröffentlichte Release `2.4.0` dokumentiert seine externen
  Blog-Endpunkte in `docs/INTEGRATION-API.md`.

Beim Wechsel auf die gemeinsame Blog-API Core und Dashboard-Assets gemeinsam
aktualisieren. Die öffentliche Website-Lese-API und die Gastkommentare behalten
ihren Vertrag.

## Security-Header der Website

Der Core sendet für jede Antwort Sicherheits-Header. Für die eigenen Seiten
(auch Vorschau, Medien, `robots.txt`, `sitemap.xml`) legt `config/security.php`
sie fest: ein Array `Header-Name => Wert`. Ein Eintrag ersetzt den Core-Standard,
`null` entfernt ihn, ein in einer Route gesetzter Header hat immer Vorrang.
`/admin` und die JSON-API behalten ihre festen, strengen Header.

```php
return [
    'Content-Security-Policy' => "default-src 'self'; img-src 'self' blob:; media-src 'self' blob:; "
        . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'",
    'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
];
```

Die Policy muss alles erlauben, was die Templates laden (Fonts, Analytics, Inline-Skripte).
Kommentare, Popups und Statistik des CMS brauchen `'self'`; `blob:` in `img-src` und
`media-src` ist für ungespeicherte Uploads in der Vorschau nötig.

Die Starter-Vorlage liefert die Datei bereits aktiv aus: Skripte und Styles nur von der
eigenen Website, keine Inline-Skripte, keine Inline-Styles (`style="…"`, `<style>`), keine
fremden Hosts, dazu eine `Permissions-Policy`. CSS gehört in Stylesheet-Dateien; Skripte
dürfen weiter `element.style` setzen. Für Fonts, Analytics oder Inline-Code die Policy
vorher erweitern, sonst blockt der Browser sie.

Über HTTPS sendet der Core `Strict-Transport-Security: max-age=31536000`, auch hinter
einem Proxy, der `X-Forwarded-Proto: https` setzt. Unterstützen alle Subdomains HTTPS,
den Header in `config/security.php` um `includeSubDomains` erweitern. Bestehende Websites ohne die Datei erhalten nur die Core-Standards
(unter anderem `frame-ancestors 'self'`).

## Bestehende Websites aktualisieren

Nach Backup die Paketquelle für den neuen Build einrichten und aktualisieren:

```sh
composer require vizyon/core:^1.2.2 --with-all-dependencies
```

Die neue Lockdatei versionieren und `composer assets` ausführen. Für ein Update
von 2.4.0 der bisherigen Serie auf den neuen Build ist keine zusätzliche
Datenbankmigration nötig.
Eigene Kommentar-Clients rufen den CSRF-Token vor dem Absenden über
`GET …/comments/token` ab. Das mitgelieferte Skript verwendet den neuen Endpunkt.

Beim Wechsel vom ursprünglichen 1.0.0 der früheren Serie die Integrationen und
die Commit-Referenz in der Lockdatei prüfen.
Im neuen Build veröffentlicht Speichern unmittelbar.

## Betrieb und Deployment

`composer assets` veröffentlicht CMS-Assets nach `public/assets/vizyon`.
`composer migrate` führt Doctrine-Migrationen für die konfigurierte Datenbank
aus; `composer media:worker` startet den Medienworker. Vor Migrationen Backup
erstellen. Keine Zugangsdaten in Git; `.env.example` nach `.env` kopieren und
anpassen. Die projektlokale `.env` wird automatisch geladen; Prozessvariablen haben Vorrang.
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
