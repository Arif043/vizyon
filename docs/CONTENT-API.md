# Komfort-API für Website-Inhalte

Verfügbar ab Vizyon **2.1.0**. Bestehende 2.0-Websites benötigen ein Core-Update;
die bisherigen Array-Zugriffe bleiben kompatibel.

`Vizyon\Api\Content` interpretiert bereits geladene öffentliche CMS-Dokumente.
Sie führt keine Datenbankabfragen oder HTTP-Aufrufe aus, liefert keine Entities
und verändert keine Daten. `CmsReader` und seine bisherigen Arrays bleiben
unverändert. Eigene Website-Adapter wie `Website\Content\ContentSource` sind für
diese allgemeinen Zugriffsfunktionen nicht mehr erforderlich.

## In normalen Website-Templates

Der Website-Controller stellt automatisch bereit:

- `$content`: Abschnitte der aktuellen Seite und allgemeine Custom-Inhalte.
- `$postContent`: konfigurierte Elemente des aktuellen Blogbeitrags; auf
  normalen Seiten eine leere Ansicht.

Die bisherigen Variablen `$sections`, `$media`, `$generalContent` und `$blogPost`
bleiben erhalten. Die komfortablen Ansichten verwenden genau dieselben Dokumente,
ohne sie erneut zu laden. Der feste Blogtext bleibt in `$blogPost['bodyHtml']`.

```php
<h1><?= $escape($content->text('hero', 'headline') ?? 'Willkommen') ?></h1>
<a href="<?= $escape($content->generalLink('contact', 'phone_link') ?? '/kontakt') ?>">
    <?= $escape($content->generalText('contact', 'phone') ?? 'Kontakt') ?>
</a>
```

Fehlende, leere oder falsch typisierte Werte liefern `null`; Listen liefern `[]`.
Eine gültige Zahl `0` bleibt erhalten. Fallbacks, Textformatierung und HTML-Escaping
sind bewusst Aufgabe der Website. Die Methoden liefern kein HTML und ergänzen
keine eigenen Standardtexte. Ein fehlendes Seitendokument wird niemals durch
einen privaten Entwurf ersetzt. Eine gewünschte 404 weiterhin selbst entscheiden.

## Methoden und verschachtelte Pfade

Pfadsegmente werden als einzelne Argumente übergeben, nicht als Punkt-Notation:

```php
$content->text('hero', 'headline');
$content->number('offer', 'price');                 // int|float|null
$content->date('offer', 'available_from');          // YYYY-MM-DD|null
$content->link('hero', 'cta');                     // URL oder null
$content->value('hero', 'cta');                    // Originalwert, z. B. URL + Label
$content->text('offer', 'details', 'note');         // Container automatisch auflösen
```

`text()` akzeptiert ausschließlich Strings und trimmt sie. `number()` akzeptiert
nur endliche Zahlen, keine numerischen Strings. `date()` prüft echte Kalendertage.
`link()` liefert `url`, die Beschriftung bleibt über `value()` zugänglich.
Die CMS-Schreibvalidierung prüft erlaubte Link-Adressen; Attribute immer escapen.
Die API verändert weder Sprach- noch Link-Präfixe.

Eine Section oder einen einzelnen Container mit `container()` eingrenzen:

```php
$details = $content->container('offer', 'details');
$note = $details?->text('note');

foreach ($content->containers('offer', 'services') as $service) {
    $id = $service->id();                          // stabile Instanz-ID
    $name = $service->text('name');
    $note = $service->text('details', 'note');
    $picture = $service->image('image');
}
```

`containers()` erhält die gespeicherte Reihenfolge. Jede Ansicht behält den
Medienbestand ihres Dokuments. Eingrenzen verändert die übergeordnete Ansicht
nicht. Fehlende Container liefern `null`, fehlende Containerlisten `[]`.

## Bilder, Bilderserien und Videos

```php
$picture = $content->image('hero', 'image');
// null oder ['src' => '…', 'alt' => '…', 'mobile' => null|['src' => '…', 'alt' => '…']]

$gallery = $content->images('gallery', 'pictures');
// Liste dieser Bilder, in gespeicherter Reihenfolge

$video = $content->video('hero', 'video');
// null oder ['src' => '…', 'mobile' => null|['src' => '…']]
```

Referenzen werden ausschließlich im zugehörigen Medien-Dokument aufgelöst.
Fehlende, nicht fertige oder falsch typisierte Medien liefern `null`; Bilderserien
überspringen diese Einträge. Fehlende Mobile-Varianten ergeben `mobile: null`;
die Website verwendet dann das Hauptmedium. Ohne Hauptmedium gibt es keinen
aufgelösten Eintrag. Dekorative Bilder behalten einen leeren Alternativtext.
Öffentliche URLs werden unverändert übernommen, nie aus IDs oder Dateipfaden
nachgebaut. Medienlisten und nach ID indizierte Medien werden beide unterstützt.

Beispiel: Den Breakpoint bestimmt die Website, nicht das CMS:

```php
<?php if ($picture = $content->image('hero', 'image')): ?>
    <picture>
        <?php if ($picture['mobile'] !== null): ?>
            <source media="(max-width: 47.99rem)"
                srcset="<?= $escape($picture['mobile']['src']) ?>">
        <?php endif; ?>
        <img src="<?= $escape($picture['src']) ?>" alt="<?= $escape($picture['alt']) ?>">
    </picture>
<?php endif; ?>
```

## Allgemeine Inhalte und Blog-Elemente

Alle Methoden sind auch auf allgemeine Custom-Inhalte anwendbar:

```php
$custom = $content->general();
$phone = $custom->text('contact', 'phone');
$logo = $custom->image('branding', 'logo');
$profiles = $custom->containers('footer', 'profiles');
$author = $postContent->text('author');
```

Die Kurzformen `generalText()` und `generalLink()` entsprechen der ursprünglich
websiteeigenen Klasse. `generalText()` wandelt zusätzlich Zahlen in Text um.
Feste Einstellungen wie Standardtitel, SEO oder Zeitzone bleiben im bisherigen
Array `$general` aus dem Website-Controller. Zeitpunkte formatiert `$dates`
(`Vizyon\Api\Dates`) nach Zeitzone und Formaten aus „Sprache und Darstellung“;
siehe [GENERAL-PREFERENCES.md](GENERAL-PREFERENCES.md).

## Eigene Services oder bestehende Einbettungen

`CmsReader` weiterhin injizieren und nur bereits geladene Dokumente einpacken:

```php
use Vizyon\Api\Content;

$document = $cms->page('home', 'de-DE');
if ($document === null) {
    // Website entscheidet: 404, Leerzustand oder statischer Fallback.
}
$generalDocument = $cms->generalContent('de-DE');
$content = Content::fromPage($document, $generalDocument);
$custom = Content::fromElements($generalDocument);
$postContent = Content::fromElements($cms->post('journal', 'de-DE', 'beitrag'));
```

Allgemeine Inhalte bei gemeinsamem Bedarf nur einmal laden und wiederverwenden.
Alternativ ersetzt `new Content($sections, $media, $generalContent)` direkt den
bisherigen Konstruktor von `Website\Content\ContentSource`. Keine eigene DB-
Verbindung, kein Token und kein HTTP-Selbstaufruf sind dafür erforderlich.
