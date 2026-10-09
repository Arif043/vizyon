# Website-Sprachen und dynamisches Routing

## Implementierter Umfang

Unter Allgemein werden aktive Sprachen und eine Standardsprache gewählt.
Die Standardsprache muss zur aktiven Liste gehören; Duplikate sind unzulässig.
Leere Listen bleiben für noch nicht eingerichtete Websites möglich.
Gespeicherte ältere Einzelsprachen werden beim Lesen als Eintragsliste behandelt,
ohne Datenbankänderung. Die vorhandene JSON-Spalte genügt; keine neue Migration.

Neben Abmelden erscheint „Inhaltssprache“ nur bei mehreren aktiven Sprachen.
Die Auswahl bleibt innerhalb der Browsersitzung erhalten; entfernte Sprachen
fallen auf die aktuelle Standardsprache zurück. Kein Dokument-Neuladen und
keine Änderung der CMS-Sprache. `api.contentLocale`, `data-content-locale` und
das Ereignis `contentlanguagechange` liefern den Kontext für künftige Editoren.
Aktuelle Titel-/SEO-Formulare bleiben websiteweit und sind noch nicht übersetzbar.
Neue Sprachen erzeugen keine Übersetzungen; Seiten-/Beitragseditoren fehlen noch.

## URLs und stabile Identität

| Aktive Sprachen | Kanonische URLs |
| --- | --- |
| Nur Deutsch | `/`, `/leistungen` |
| Deutsch und Englisch | `/de/`, `/de/leistungen`, `/en/`, `/en/services` |

Präfixe sind stabil: de-DE → de, de-AT → de-at, de-CH → de-ch,
en-GB → en, en-US → en-us; die weiteren Sprachen verwenden fr/es/it/nl/pt/pl/tr.
Sie werden nur bei mehreren aktiven Sprachen angefügt, auch für die Standardsprache.
Regionale Varianten behalten ihr Kürzel beim Hinzufügen/Entfernen anderer Sprachen.

Das Config-Schema erlaubt weiterhin `path` für einen gemeinsamen Pfad oder
`paths` für sprachabhängige Pfade **ohne** Präfix. Sind beide vorhanden, gilt
`paths` ohne Rückfall auf `path` für fehlende Einträge. Beispiel:

```json
{
  "services": {
    "paths": { "de-DE": "/leistungen", "en-GB": "/services" }
  }
}
```

Dies ist eine Pfadzuordnung, keine vollständige CMS-Config. `services` ist die
stabile Seitenidentität; Sprache wechseln heißt dieselbe Seite in anderer Sprache
auflösen, nicht einen Präfix im bisherigen URL-String austauschen.

## Frontend-Integration

`GET /api/v1/general` liefert `presentation.languages`, `presentation.language`
(Standardsprache) und `routing` mit `defaultLocale`, `prefixMode: "auto"`,
`multilingual`, sowie `languages: [{locale, prefix, label}]`.

Der portable JavaScript-Adapter liegt in `public/assets/js/website/routing.js`:

```js
const router = new WebsiteRouter(settings.routing, settings.pages);
const href = router.url('services', 'en-GB');
const result = router.resolve(window.location.pathname);
```

`WebsiteRouter` muss aus dem Adapter importiert werden. `settings` stammt aus dem
Snapshot (`$routingSettings` im PHP-Template), nicht aus der DB-basierten General-API.
PHPs `WebsiteRouterFactory` liest ebenfalls nur `var/website/routing.json` und
prüft die Pfade gegen das Register. Initialisierung und automatische Aktualisierung
bei Sprachänderungen: [ROUTING-SNAPSHOT.md](ROUTING-SNAPSHOT.md).
Es werden ausschließlich tatsächlich veröffentlichte Seiten/Sprachen übergeben.
Navigation, Sprachwechsel, Sitemap und SEO verwenden dieselbe `url()`-Funktion.

`resolve()` liefert `pageKey`, `locale`, `canonicalPath`, `redirectStatus`;
unbekannte Pfade oder fehlende Sprachfassungen ergeben `null` (Frontend: 404).
Unsichere Pfade, doppelte URLs und Sprachalias-Kollisionen werden abgewiesen.
Pfadargumente enthalten weder Query noch Fragment; bekannte Parameter muss das
Frontend beim Weiterleiten separat übernehmen.

Beim Aktivieren mehrerer Sprachen wird `/leistungen` zum 301-Kandidaten für
`/de/leistungen`; beim Zurückwechseln zu Deutsch leitet `/de/leistungen` auf
`/leistungen`. `/en` wird bei aktivem Englisch zur kanonischen Startseite
aufgelöst. Entfernte Sprachen werden nicht auf anderssprachige Inhalte umgeleitet.
Historisch geänderte Slugs benötigen eine zusätzliche Weiterleitungstabelle.

**Die Adapter führen selbst keine HTTP-Weiterleitungen aus.** Der angebundene
`WebsiteController` übernimmt die 301-Antworten beim gemeinsamen Document Root.
Das CMS liegt unter `/admin`, Login unter `/admin/login`; API-Routen bleiben
unverändert. Das Website-Register ist noch leer; Templates werden wie in
[WEBSITE-ROUTING.md](WEBSITE-ROUTING.md) angebunden. Config-Loader, Übersetzungswerte, Veröffentlichung und `hreflang`-
Ausgabe sind spätere Schritte, nicht durch den Router automatisch implementiert.

## Prüfung

`composer test:website-routing` und `composer test:website-languages` prüfen
Präfixe, Auflösung, Weiterleitungen, sichere Pfade, ORM-Persistenz und alte Clients.
`node --test tests/website-routing.mjs tests/content-language.mjs` prüft den
Frontend-Adapter und Lade-/Fehler-/Leer-/Erfolgszustände des Header-Wählers.
