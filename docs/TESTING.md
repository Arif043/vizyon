# Testen ohne Netz, SMTP, Datenbankserver und Uhr

Die Test-Doubles liegen unter `src/Testing/` (Namespace `Vizyon\Testing`). Sie gehören zum
Composer-Paket, damit auch Website-Projekte sie in ihren Tests verwenden können.

Tests sind einfache PHP-Skripte (`php tests/<name>.php`, meist mit Composer-Skript `test:*`).
Assertions laufen über `authCheck(bool, string)` aus `tests/Feature/Auth/helpers.php`.
Die Doubles selbst prüft `composer test:testing`.

## Repositories werden nicht gemockt

Die Repositories sind `final` und erweitern Doctrines `EntityRepository`; Schnittstellen dafür
gibt es nicht. Ein Mock würde zudem genau das nicht prüfen, was schiefgehen kann: DQL, Mapping
und Transaktionen. Stattdessen läuft eine echte, flüchtige Datenbank: SQLite im Speicher mit dem
Schema aller Entities. Grenze: SQLite ist nicht MariaDB. Sperren, Parallelität und Migrationen
brauchen weiter die eigenen Tests gegen die echte Datenbank.

```php
$manager = MemoryDatabase::create();          // oder MemoryDatabase::create('demo_')
$manager->persist(new User('anna', 'hash'));
$manager->flush();
```

## Doubles

E-Mail:

```php
$mail = new FakeMailTransport();
$mail->failNext(1);                           // nächster Versand wirft MailTransportFailed
$mail->configured = false;                    // Installation ohne SMTP
$mail->to('anna@example.test'); $mail->last(); $mail->count(); $mail->clear();
```

Newsletter-Dienst (Schnittstelle `NewsletterGateway`, heute Hostinger Reach):

```php
$reach = new FakeNewsletter();                // new FakeNewsletter(false, false): nicht eingerichtet
$reach->refuse('falsch@example.test');        // nur diese Adresse ablehnen
$reach->fail();                               // Dienst für alle ausgefallen, bis recover()
$reach->added;                                // [E-Mail, Notiz, Tags?]
```

Zahlen des Newsletter-Dienstes (Schnittstelle `NewsletterReports`, heute Hostinger Reach):

```php
$reports = new FakeNewsletterReports();       // new FakeNewsletterReports(false): nicht eingerichtet
$reports->automation('a1', 'Willkommen', 12); // Id, Name, gestartet, in Arbeit, fertig, fehlgeschlagen
$reports->mail('m1', 'Betreff', 10, 5, 2);    // Id, Betreff, gesendet, geöffnet, geklickt, abgemeldet, unzustellbar
$reports->steps('a1', 'new_contact', ['m1' => 1440]); // Auslöser; E-Mail => Wartezeit in Minuten davor
$reports->fail();                             // bis $reports->failure = null
```

`TestApp` setzt es ein und stellt es als `$test->reports` bereit.

Aufgaben von `mail:send`:

```php
$task = new FakeMailTask('Counted {runs}.');  // $task->runs
$broken = new FakeMailTask(failure: new RuntimeException('weg'));
```

Sitzung: `new MemorySession()` mit den Zählern `starts`, `closes`, `rotations`.

Uhr (für alle Dienste mit `?Closure $clock`):

```php
$clock = new FixedClock('2026-12-05 10:00');  // ohne Zone: UTC
$series = new FunnelCounter($manager, $clock->closure());
$clock->advance('+2 days');
$store = new PreviewStore(new MemorySession(), $clock->timestamps()); // Unix-Zeit
```

Website-Verträge (für Templates ohne Datenbank):

```php
$cms = (new StubCmsReader(['defaultTitle' => 'Demo']))
    ->addPage('home', 'de-DE', ['title' => 'Start', 'sections' => []])
    ->addPost('journal', 'de-DE', ['slug' => 'erster', 'title' => 'Erster Beitrag']);
$appointments = (new StubPublishedAppointments())->addService('Erstgespräch', 30);
$preview = (new StubPreviewReader())->addPage('home', 'de-DE', ['title' => 'Entwurf']);
```

Die Stubs prüfen keine Inhaltsdefinitionen und lösen keine Medien auf; die Dokumente werden so
ausgeliefert, wie sie übergeben wurden.

## Ganze Anwendung: `TestApp`

```php
<?php

declare(strict_types=1);

use Vizyon\Testing\TestApp;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

$test = TestApp::create();
try {
    $csrf = $test->signIn();                  // erster Administrator, gibt den CSRF-Header zurück
    [$status, $body] = $test->json('GET', '/api/v1/auth/session', headers: $csrf);
    authCheck($status === 200, 'Sitzung wird geliefert.');
} finally {
    $test->cleanUp();                         // löscht nur selbst angelegte Verzeichnisse
}
```

- `$test->mail`, `$test->newsletter`, `$test->session`, `$test->manager`, `$test->get(Klasse::class)`.
- `TestApp::create(projectDirectory: $website)` nutzt `config/website.php` und Templates eines
  Website-Projekts. Dessen `.env` wird in den Prozess geladen; Datenbank, Mail und Reach werden
  trotzdem ersetzt, Schreibpfade liegen im Testverzeichnis.
- `writeContent([...])` schreibt die `cms.json` des Tests.
- Eine eigene Uhr setzt man je Dienst vor dem ersten Zugriff:
  `$test->app->getContainer()->extend(FunnelCounter::class)->setConcrete(new FunnelCounter($test->manager, $clock->closure()));`
- `TestApp` startet über `ApplicationFactory`, nicht über `bootstrap.php`: Letzteres lädt
  `vendor/autoload.php` neben sich, das es im installierten Paket nicht gibt.

- `composer test:emails`: wiederverwendbare E-Mails, Vorschau, Versand und Sperrliste;
  `tests/funnel-pages.php` (in `test:funnels`): Seiten der Funnels;
  `tests/funnel-pages-migration.php` (in `test:funnel-signup`): Übernahme in `cms_funnel_pages`;
  `tests/email-migration.php` (in `test:funnel-migration`): Übernahme der Texte.
  `tests/funnel-rename-migration.php` (in `test:funnel-signup`): Umbenennung der Funnel-Tabellen mit Daten,
  Präfix, Wiederaufnahme und Rückbau.
  `tests/funnel-columns-migration.php` (in `test:funnel-signup`): Umbenennung der Spalten, Index- und
  Fremdschlüsselnamen und der gespeicherten Mailtext-Bezeichner, Zuordnung zum ORM, Wiederaufnahme und Rückbau.
- `tests/funnel-outside.php` (in `test:funnels`): Aufhänger draußen (Text, Temperatur, Link auf die
  Landingpage) und eingebettetes Formular mit Aufhänger.
- `tests/funnel-bridge-removal-migration.php` (in `test:funnel-migration`): Entfernen der Brückenseite samt
  Medien, Hook-Angabe und Zählern, mit Präfix, Wiederaufnahme und Rückbau.
- `tests/funnel-chaining.php` (in `test:funnels`) und `tests/funnel-chaining-ui.mjs`:
  „Danach“, Funnels als Ziel, Übergänge, Wertleiter.
- `tests/funnel-economics.php` (in `test:funnels`) und `tests/funnel-economics-ui.mjs`:
  Kosten je Zeitraum, Schätzung, Urteil, Schnittstelle für echte Umsätze, Seitenfeld.

Bewerbungs-Funnel: `tests/application-funnel.php` (in `test:funnels`) und `tests/application-ui.mjs` (in `npm test`).

`tests/sale-funnel.php` und `tests/stripe-checkout.php` (in `composer test:funnels`) prüfen den Verkaufs-Funnel mit `FakePaymentGateway` und den Stripe-Adapter ohne Netz. `TestApp` ersetzt `PaymentGateway` durch das Testdoppel.
