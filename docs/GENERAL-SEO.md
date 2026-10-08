# Websiteweites SEO

## Einordnung in den Config-Vertrag

Dieses Dokument beschreibt die aktuell implementierte, feste SEO-Maske.
Allgemeines SEO bleibt wie Standardtitel und Favicon fest im CMS integriert:
Felder, Validierung und Dialog sind unabhängig von der Config; die Werte bleiben
editierbar und werden in der Datenbank gespeichert. `general.seo` ist reserviert.
Nur seitenspezifisches SEO wird unter `content.<pageKey>.seo` konfiguriert;
siehe [CONFIGURATION.md](CONFIGURATION.md). Es gibt keinen speziellen
`seo`-Elementtyp und keine Migration des allgemeinen SEO in Config-Container.

## Bedienung

Unter **Allgemein → SEO-Einstellungen** öffnet sich ein Dialog: Desktop
zentriert, mobil vollflächig und scrollbar. Administratoren können speichern,
andere Gruppen sehen die Werte schreibgeschützt. Schließen/Escape behalten den
Entwurf bis zum Verlassen des Dashboards. Während des Speicherns wird Schließen
verhindert. Fehler erhalten Eingaben und bieten eine Wiederholung.

SEO wird per nativem `fetch` unabhängig von Titel/Favicon gespeichert. Die
Head-Vorschau ist escaped Text, kein ausgeführtes HTML. Leere Felder entfernen
ihren Tag; eine leere Konfiguration erzeugt keine zusätzlichen Tags.

## Unterstützte Tags

| Feld | Head-Tag | Grenze |
| --- | --- | --- |
| `description` | `meta name="description"` | 500 Unicode-Zeichen |
| `author` | `meta name="author"` | 200 Zeichen |
| `robots` | `meta name="robots"` | leer oder index/noindex + follow/nofollow |
| `ogSiteName` | `meta property="og:site_name"` | 200 Zeichen |
| `twitterCard` | `meta name="twitter:card"` | leer, summary, summary_large_image |
| `twitterSite` | `meta name="twitter:site"` | @ + 1–15 Buchstaben/Ziffern/Unterstriche |

Kein beliebiges HTML, Script, Refresh oder frei definierter Tag wird akzeptiert.
Mehrzeilige Texte werden zu einzeiligem Content normalisiert. HTML-Klammern,
ungültige Typen und unbekannte Felder werden abgewiesen. Der Standardtitel ist
separat. Canonical-URL, og:url, Vorschaubilder und Seiten-Overrides gehören
in das spätere Seiten-/Frontend-Modul, nicht in diese globalen Einstellungen.

## API und Frontend-Integration

`POST /api/v1/admin/general/seo` akzeptiert JSON mit den obigen Feldern und
benötigt Administratorrechte sowie `X-CSRF-Token`. Es ersetzt nur SEO-Werte;
fehlende Felder werden geleert. Titel-/Favicon-Updates erhalten SEO.

`GET /api/v1/general` liefert zusätzlich `seo` (Formularwerte) und `headTags`
(nichtleere, validierte Tag-Deskriptoren), beispielsweise:

```json
{"name":"description","content":"Unsere Website"}
```

Das angebundene Frontend muss `headTags` serverseitig in seinen `<head>` rendern.
`templates/website/seo-head.php` ist eine wiederverwendbare PHP-Teilansicht mit
HTML-escaping. Sie wird absichtlich **nicht** in den CMS-Head eingebunden:
die Verwaltung behält `noindex, nofollow`. Eine Website-Frontend-Anwendung ist
in diesem Repository noch nicht implementiert. Tags pro name/property nur einmal
ausgeben; spätere Seiten-Overrides ersetzen den entsprechenden globalen Tag.
Robots-Vorgaben ersetzen keinen Zugriffsschutz; `noindex` betrifft die ganze
angebundene Website.

## Speicherung und Prüfung

Doctrine speichert SEO in einer nullable JSON-Spalte des Website-Singletons;
bestehende Installationen bleiben ohne SEO-Tags. Migration: `composer migrate`
(`Version20261008220000`). Rollback entfernt nur SEO-Konfiguration. Updates
verwenden denselben transaktionalen Schreib-Lock wie allgemeine Einstellungen.

`composer test:seo` prüft Persistenz, Validierung, Rechte, CSRF, Entfernen,
unabhängige Updates und sicheres Head-Rendering.
`node --test tests/seo-ui.mjs` prüft Dialogzustände, AJAX, Entwürfe und Vorschau.

Referenzen: [Google: Meta-Tags](https://developers.google.com/search/docs/crawling-indexing/special-tags),
[Google: Robots](https://developers.google.com/search/docs/crawling-indexing/robots-meta-tag)
und [Open Graph](https://ogp.me/).
