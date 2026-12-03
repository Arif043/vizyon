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

Unter **Allgemein → Allgemeines SEO** schiebt sich eine eigene Seite herein
(`#general/seo`, zurück über „‹ Allgemein“).
Ein Info-Icon neben jedem Feld, das HTML-Tags erzeugt, zeigt diese Tags mit dem
aktuellen Wert und ihren Bedingungen (Zuordnung in `public/assets/js/dashboard/head-tags.js`).
Das gilt in ganz **Allgemein**: Standardtitel, Favicon, alle SEO-Felder einschließlich der
JSON-LD-Felder (Website-Name, Kurzname, Herausgeber, Logo), Social-Media-Profile (`sameAs`)
und die unterstützten Sprachen (`hreflang`, `og:locale`), außerdem Seitentitel und
seitenspezifisches SEO. Jedes Feld hat eine kurze Beschreibung darunter. Administratoren können speichern,
andere Gruppen sehen die Werte schreibgeschützt. Schließen/Escape behalten den
Entwurf bis zum Verlassen des Dashboards. Während des Speicherns wird Schließen
verhindert. Fehler erhalten Eingaben und bieten eine Wiederholung.

Eingaben werden beim Verlassen eines Felds und vor dem Speichern geprüft.
Konkrete Hinweise stehen direkt am Feld; beim Korrigieren verschwinden sie,
sobald der Wert gültig ist. Eine fokussierbare Fehlerübersicht verlinkt alle
betroffenen Felder, wechselt nötigenfalls zur fehlerhaften Textsprache und öffnet
„Erweitert“. Größen-/Formatfehler an Bildern werden dem jeweiligen Upload zugeordnet.
Backend-Fehler liefern `error.fields` mit Schlüsseln wie `titleTemplate`, `preview`
oder `translations.en-GB.titleTemplate`. Eingabefehler zeigen keinen wirkungslosen
Retry-Button; Verbindungsfehler bieten weiterhin „Erneut versuchen“.

SEO wird per nativem `fetch` unabhängig von Titel/Favicon gespeichert. Die
Head-Vorschau ist escaped Text, kein ausgeführtes HTML. Leere Felder entfernen
ihren Tag; eine leere Konfiguration erzeugt keine zusätzlichen Tags.

„Head-Tags ansehen“ zeigt eine illustrative Startseiten-Ausgabe einschließlich
Titelvorlage, Meta-Tags und WebSite-/Organization-JSON-LD. Es berücksichtigt die
ausgewählte Textsprache, gespeicherte Bilder und Social-Profile. Eine neue
Bildauswahl bzw. Entfernung blendet die bisherigen Bild-Tags in der Vorschau aus;
die neue URL steht erst nach erfolgreichem Speichern bereit. Ohne konfigurierte
Origin wird `https://example.invalid` ausdrücklich als Beispiel verwendet, nicht
als tatsächliche Frontend-URL. Hinweise erklären Feldabhängigkeiten: Kurzname
benötigt Website-Name, Logo einen Herausgeber und Bildalternativtext ein Bild.
Canonical/hreflang benötigen eine konkrete veröffentlichte Seite und werden hier
nicht erfunden. Der eigentliche Frontend-Vertrag bleibt unverändert.

## Unterstützte Tags

| Feld | Head-Tag | Grenze |
| --- | --- | --- |
| `description` | `meta name="description"` | 500 Unicode-Zeichen |
| `author` | `meta name="author"` | 200 Zeichen |
| `robots` | `meta name="robots"` | leer oder index/noindex + follow/nofollow |
| `ogSiteName` | `meta property="og:site_name"` | 200 Zeichen |
| `googleVerification` | `meta name="google-site-verification"` | maximal 256 Zeichen, nur Buchstaben/Ziffern/Unterstrich/Bindestrich |

Twitter-/X-Konto und Vorschauart sind keine Formularfelder mehr. Die
Website-Ausgabe leitet `twitter:title` und `twitter:description` aus dem effektiven
Seitentitel bzw. der Beschreibung ab. Mit nutzbarem Vorschaubild wird
`twitter:card=summary_large_image` erzeugt, andernfalls `summary`. Bild und
Alternativtext liefern `twitter:image` und `twitter:image:alt`. Die Vorschau
zeigt dieselbe automatische Ableitung. Profil-Links gehören ausschließlich zu
Social-Media-Profilen; `twitter:site` wird nicht ausgegeben.
Die alten JSON-Schlüssel `twitterCard` und `twitterSite` werden beim Lesen oder
bei Anfragen älterer Clients ignoriert und nicht mehr zurückgegeben. Ein erneutes
Speichern entfernt sie aus der SEO-Konfiguration; keine Migration erforderlich.

## Website-Identität, Titel und Bilder

`titleTemplate` erlaubt freien Text (300 Zeichen), ohne vorgeschriebene Struktur.
`{Seitentitel}` und `{Website-Name}` werden optional ersetzt, beispielsweise in
`{Seitentitel} – {Website-Name}`. Ohne diese Platzhalter wird der eingegebene Text
direkt als Titel verwendet; andere geschweifte Klammern bleiben normaler Text.
`websiteName` und `websiteAlternateName` (je 200 Zeichen) beschreiben
die Website, `publisherName` (200 Zeichen) den Herausgeber. `previewAlt` (300 Zeichen)
beschreibt das Standard-Vorschaubild. Verifizierung steht unter **Erweitert**;
nur den content-Wert eintragen, kein HTML. Es erfolgt keine Verbindung zu Google.

Der Textsprachwähler bietet aktive Sprachen und bereits gespeicherte Übersetzungen.
`translations[locale]` kann Beschreibung, Titelvorlage, Open-Graph-Websitename,
Website-Name/Kurzname und Bildalternativtext überschreiben. Leere Übersetzungswerte
erben die allgemeine Vorgabe. Andere Felder und Bilddateien gelten für alle Sprachen.
Es werden keine automatischen Übersetzungen erstellt.

Vorschaubild und Herausgeberlogo werden unabhängig vom Favicon gepflegt. Für
Uploads akzeptiert derselbe Endpoint multipart: `seo` als JSON-String, optional
`preview` und `logo` als Bilddateien (PNG/JPEG/WebP, maximal 20 MB).
`removePreview=1` bzw. `removeLogo=1` entfernt das jeweilige Bild. Gleichzeitiges
Entfernen/Ersetzen ist unzulässig. `seoMedia.preview` und `seoMedia.logo` im
General-API-Ergebnis liefern die optimierten Medienreferenzen.

Optimierung erfolgt vor der gemeinsamen Transaktion; Originale werden nicht
dauerhaft gespeichert. Fehler verwerfen neue Dateien, alte Bilder bleiben bis
zum Commit erhalten. Danach werden unreferenzierte alte Bilder vollständig
gelöscht; unterbrochene Bereinigungen übernimmt der Medienworker.

Kein beliebiges HTML, Script, Refresh oder frei definierter Tag wird akzeptiert.
Mehrzeilige Texte werden zu einzeiligem Content normalisiert. HTML-Klammern,
ungültige Typen und unbekannte Felder werden abgewiesen. Der Standardtitel ist
separat. Canonical-URL und og:url werden automatisch aus dem Website-Routing
abgeleitet, nicht als globale URLs eingegeben.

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
die Verwaltung behält `noindex, nofollow`. Kundentemplates müssen diese Ausgabe
einbinden. Tags pro name/property nur einmal ausgeben.
Robots-Vorgaben ersetzen keinen Zugriffsschutz; `noindex` betrifft die ganze
angebundene Website.
`noindex` wirkt nur auf URLs, die `robots.txt` nicht sperrt; siehe
[ROBOTS.md](ROBOTS.md).

Die Website-Integration erhält `$seoTitle`, `$headTags`, `$headLinks` und
`$structuredData`. Die Teilansicht rendert auch Titel, Links und sicher kodiertes
JSON-LD; bestehende Templates dürfen keinen zweiten `<title>` hinzufügen.
Das veröffentlichte Seitenregister unterstützt optional `title` sowie
`seo.title` (vollständiger Titel statt Vorlage), `seo.description`, `seo.image`
und `seo.imageAlt`. Dies ist ein Integrationsvertrag, kein fertiger Seiteneditor.
Die allgemeine öffentliche API liefert Rohwerte, keine seiten-/sprachaufgelöste Ausgabe.

`WEBSITE_ORIGIN=https://example.com` ist eine vertrauenswürdige Laufzeitvariable
(nur Schema/Host und optional Port; kein Pfad oder Zugangsdaten).
`APP_BASE_PATH` wird separat berücksichtigt; der Host-Header wird nicht verwendet.
Ohne Origin werden absolute URL-Tags und JSON-LD ausgelassen und `/sitemap.xml`
liefert 404. Ohne angebundene Seiten ebenfalls.

Canonical- und hreflang-Links verwenden veröffentlichte Routingpfade und erfinden
keine Sprachfassungen.

### Sitemap (automatisch)

`/sitemap.xml` entsteht bei jedem Abruf aus dem gespeicherten Stand (`SitemapService`):
alle Seiten mit Adresse in jeder aktiven Sprache, ihre veröffentlichten Blogbeiträge und
`<lastmod>` (Seiten: letztes Speichern, das den öffentlichen Inhalt geändert hat; Beiträge: ebenso
`publishedAt`). Speichern ohne inhaltliche Änderung verschiebt den Zeitpunkt nicht; der
Vergleich ignoriert die Schlüsselreihenfolge der JSON-Spalten (`JsonDocument::same`). Seiten mit
eigenem `noindex` (Seitenfeld `seo.robots`) fehlen. Höchstens 50.000 URLs.
404 ohne `WEBSITE_ORIGIN`, ohne angebundene Seiten, bei „Suchmaschinen: Nicht indexieren“
oder wenn nichts indexierbar ist. Die robots.txt erhält dann automatisch
`Sitemap: <Origin>/sitemap.xml` ([ROBOTS.md](ROBOTS.md)); der Dialog „robots.txt“ zeigt
Status und URL-Anzahl. Suchmaschinen werden nicht aktiv benachrichtigt. `WebSite` und `Organization` werden auf Startseiten erzeugt;
`sameAs` übernimmt vorhandene Social-Profile. Kontaktdaten werden nicht dupliziert.

## Speicherung und Prüfung

Doctrine speichert SEO in einer nullable JSON-Spalte des Website-Singletons;
bestehende Installationen bleiben ohne SEO-Tags. Migration: `composer migrate`
(`Version20261008220000`). Rollback entfernt nur SEO-Konfiguration. Updates
verwenden denselben transaktionalen Schreib-Lock wie allgemeine Einstellungen.
`Version20261014120000` ergänzt nullable Medienreferenzen für Vorschaubild/Logo;
vor Migrationen ein Backup anlegen. Vorhandene SEO-Werte bleiben erhalten.

`composer test:seo` prüft Persistenz, Validierung, Rechte, CSRF, Entfernen,
unabhängige Updates und sicheres Head-Rendering.
`node --test tests/seo-ui.mjs` prüft Dialogzustände, AJAX, Entwürfe und Vorschau.
`composer test:seo-extensions` prüft Sprachvarianten, Titelvererbung, JSON-LD,
optimierte Bilder und referenzsicheres Ersetzen/Entfernen.

Referenzen: [Google: Meta-Tags](https://developers.google.com/search/docs/crawling-indexing/special-tags),
[Google: Robots](https://developers.google.com/search/docs/crawling-indexing/robots-meta-tag)
und [Open Graph](https://ogp.me/).
