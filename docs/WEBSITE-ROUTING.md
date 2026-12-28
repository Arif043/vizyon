# Gemeinsamer Document Root für CMS und Website

Die Vorlage für neue Website-Projekte liegt im eigenen Repository
[`Arif043/vizyon-starter`](https://github.com/Arif043/vizyon-starter).

`WebsiteService` akzeptiert optional einen projektspezifischen Inhaltsprovider
(`readContent`). Er erhält Seiten-Key, Locale und bei Beitragsseiten die veröffentlichte
`?array $post`-Fassung erst nach erfolgreicher Routenauflösung. Seine `title`-/`seo`-Werte ergänzen die Head-Erzeugung; weitere
Werte stehen dem Website-Template zur Verfügung. Ohne Provider bleiben
CMS-Entwürfe unverändert privat. Ein produktiver Provider muss ausschließlich
freigegebene Inhalte lesen.

## Installation und reservierte Pfade

Apache verwendet `public/` als DocumentRoot, nicht den Projektordner. Die
vorhandene `.htaccess` leitet Anwendungsanfragen an `public/index.php`; echte
Dateien werden direkt ausgeliefert. Lokal übernimmt `public/router.php` diese
Aufgabe (`composer start`). `APP_BASE_PATH` bleibt bei Installation im Root leer.
Bei Paketinstallation gehören Register, Templates und `var/` dem Website-Projekt;
CMS-Assets liegen unter `/assets/vizyon`. Siehe [PRIVATE-PACKAGE.md](PRIVATE-PACKAGE.md).

| Pfad | Verwendung |
| --- | --- |
| `/admin` | CMS-Dashboard; Tabs beispielsweise `/admin#pages` |
| `/admin/login`, `/admin/register` | Anmeldung und Registrierung |
| `/api/v1/...` | Unveränderte JSON-API, einschließlich Auth und Verwaltung |
| `/assets/...`, `/media/...`, `/health` | Dateien, optimierte Medien, Status |
| `/...` bzw. `/de/...`, `/en/...` | Öffentliche Website |

`/admin/` leitet auf `/admin` um; alte `/login`- und `/register`-Links erhalten
301-Weiterleitungen. Diese Namen und die Infrastruktur-Präfixe sind für
Website-Seiten reserviert, auch in sprachabhängigen Pfaddefinitionen.
`/` gehört ausschließlich der Website und zeigt niemals das Dashboard.

## Website-Templates anbinden

`config/website.php` ist das entwicklerseitige Register veröffentlichter
Frontend-Seiten. Es ist standardmäßig leer: Ohne angebundene Seiten liefern
Website-Anfragen 404. Es ersetzt nicht den noch ausstehenden CMS-Config-Interpreter
oder einen Veröffentlichungsworkflow. Später muss die Pfadliste aus der
Inhaltskonfiguration und tatsächlich veröffentlichten Sprachfassungen entstehen.

Beispiel für das Register, nachdem passende Templates erstellt wurden:

```php
return [
    'home' => [
        'paths' => ['de-DE' => '/', 'en-GB' => '/'],
        'template' => 'website/home',
    ],
    'services' => [
        'paths' => ['de-DE' => '/leistungen', 'en-GB' => '/services'],
        'template' => 'website/services',
    ],
    'journal' => [
        'path' => '/journal',
        'template' => 'website/journal',
        'postTemplate' => 'website/post', // Optional: sonst dasselbe Seitentemplate.
    ],
];
```

Templates liegen unter `templates/website/`, hier `home.php` und `services.php`.
Der Name im Register hat keine Dateiendung. Nur sichere `website/*`-Templates
sind erlaubt; Template-Namen stammen nie aus der URL oder Benutzereingaben.
Mindestens eine Website-Sprache muss unter Allgemein aktiviert sein.

Templates erhalten `$pageKey`, `$locale`, `$basePath`, `$general`, `$headTags`,
`$routingSettings` und `$websiteRouter`. Website-Inhalte und deren Übersetzungen müssen separat
geladen werden; der Router erfindet keine Inhalte. Texte mit `$escape()` ausgeben.
Links verwenden beispielsweise:

```php
<a href="<?= $escape($basePath . $websiteRouter->url('services', $locale)) ?>">
    Leistungen
</a>
```

## Auflösung und Weiterleitungen

Konkrete CMS-/API-Routen werden vor dem Website-Fallback registriert.
`WebsiteController` ruft den Service auf, rendert die bekannte kanonische Seite
oder sendet einen HTTP-301-Redirect mit `Location`. Unbekannte Seiten, fehlende
Sprachfassungen und Infrastrukturpfade ergeben 404 statt eines CMS-/SPA-Fallbacks.
Routing und Präfixe werden ausschließlich aus `var/website/routing.json` gelesen,
ohne DB-/API-Zugriff. Beiträge ergänzen dieses Seitenrouting dynamisch: Erst nach
Auflösung eines konfigurierten Blog-Elternpfads liest `WebsiteBlogRouter` die
veröffentlichte Fassung einschließlich Slug/Weiterleitung aus der DB. Exakte
konfigurierte Seiten haben immer Vorrang. Inhalte bleiben in der DB; Initialisierung und Aktualisierung
siehe [ROUTING-SNAPSHOT.md](ROUTING-SNAPSHOT.md). Query-Parameter bleiben bei Sprachalias-Redirects
erhalten; Fragmente erreichen den Server nicht.

Eine Sprache bedeutet kein Präfix, mehrere bedeuten Präfixe für alle Sprachen.
Für JavaScript-Navigation steht derselbe Adapter unter
`public/assets/js/website/routing.js` bereit. Details: [MULTILINGUAL.md](MULTILINGUAL.md).
Bei Unterverzeichnis-Installation ist `$basePath` allen erzeugten Links
voranzustellen und vor `resolve()` zu entfernen. CMS-/API-Pfade bleiben ohne
Sprachpräfix. Für Blog-Beiträge erzeugt
`$websiteRouter->postUrl('journal', $post['slug'], $locale)` einen vollständigen
sprachabhängigen Pfad unterhalb des Themas. Titeländerungen wirken erst nach
erneuter Veröffentlichung; historische Beitrags-Slugs erhalten 301-Weiterleitungen.
Siehe [BLOG.md](BLOG.md) für Titelableitung, Kollisionen und Veröffentlichungsgrenzen.
Eigene `WebsiteService`-Instanzen übergeben den registrierten `WebsiteBlogRouter`
und danach, nach dem Leser der Beitragslisten, den `WebsiteDownloadRouter` für die
eigenen Seiten von Downloads ([DOWNLOADS.md](DOWNLOADS.md#eigene-seite)); er wird
nach Seiten und Beiträgen gefragt. Beitragsviews erhalten `blogPost`; dessen
`bodyHtml` stammt aus dem sicheren Rich-Text-Renderer, übrige Texte werden escaped.

## Tests

`composer test:bootstrap` prüft CMS-Pfade, Assets, Alias-Redirects und 404/405.
`composer test:website-http` prüft Rendering, echte Redirects, Doctrine-Einstellungen,
Query-Parameter, reservierte Pfade und Unterverzeichnisse mit isoliertem SQLite.
`composer test:website-routing` und `node --test tests/website-routing.mjs`
prüfen PHP-/JavaScript-Parität; Auth-Navigation wird mit
`node --test tests/Feature/Auth/navigation.mjs` geprüft. Beitrags-URLs benötigen
Migration `Version20261021090000`; `composer test:blog-urls` prüft deren Zusammenspiel
mit Titeln, Sprachen, Unterverzeichnis-Installation und URL-Historie.

## Öffentliche Fehlerseiten

Vizyon zeigt eigene HTML-Seiten für HTTP 404, 405, 500 und 503. Die Fehlerseiten
verwenden das Vizyon-Theme und funktionieren auch bei fehlender Routingdatei.
Sie werden mit `Cache-Control: no-store` und `X-Robots-Tag: noindex` ausgeliefert.
API- und Infrastrukturpfade verwenden ihre bisherigen Fehlerantworten.
Für bestehende Website-Projekte veröffentlicht `composer assets` das Stylesheet.
