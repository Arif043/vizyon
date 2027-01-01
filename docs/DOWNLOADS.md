# Downloads (Lead-Magnet)

Betreiber laden im Dashboard Dateien hoch (Leitfäden, Checklisten) und
veröffentlichen sie. Besucher bekommen sie über einen Website-Baustein: frei
oder gegen eine bestätigte E-Mail-Adresse. Feature-Ordner:
`src/Feature/Download/`, Migration `Version20261211090000`.

## Entscheidungen

- **Zugang pro Datei:** „Gegen E-Mail-Adresse“ (Standard), „Gegen
  Newsletter-Anmeldung“ (Newsletter-Tausch, siehe unten) oder „Frei“.
- **Double-Opt-in:** Der Besucher gibt seine Adresse an und bestätigt den
  Hinweis zur Datenverarbeitung. Er bekommt eine Mail mit einem Link. Erst der
  Download über diesen Link bestätigt die Adresse. Der Link gilt 7 Tage. Betreff
  und Text der Mail sind unter „E-Mails → Systemtexte“ bearbeitbar
  ([MAIL-TEXTS.md](MAIL-TEXTS.md)); der Ablauf steht in der Zeitzone der Website.
- **Newsletter getrennt:** Eine eigene, nicht vorausgewählte Checkbox, nur wenn
  für die Datei ein Newsletter-Text gepflegt ist. Sie zählt erst nach der
  Bestätigung. Vizyon versendet keine Newsletter: bestätigte Kontakte mit
  Einwilligung gehen an Hostinger Reach (siehe unten) oder per CSV-Export an
  einen anderen Dienst. Eine feste Reihe von Follow-up-E-Mails je Datei kann
  Vizyon selbst senden ([FUNNELS.md](FUNNELS.md)).
- **Funnel:** Jede Datei gegen E-Mail-Adresse ist ein Funnel als feste Kette:
  Quellen, Aufhänger, nächster Schritt, Follow-up-E-Mails und Zahlen je Schritt
  stehen in [FUNNELS.md](FUNNELS.md).
- **Nachweis:** Zu jedem Kontakt werden Hinweistext, Newsletter-Text, Zeitpunkt
  der Anforderung und der Bestätigung gespeichert (Art. 7 Abs. 1 DSGVO).
- **Integration:** Core-Partial plus öffentliche API, wie bei den Kommentaren.
- **Kontakte:** Liste mit Filter und CSV-Export, einzelne Kontakte löschbar.

Neben Dateien gibt es die reine Newsletter-Anmeldung ohne Datei
(`newsletterOnly`, Migration `Version20261231110000`), siehe
[FUNNELS.md](FUNNELS.md#newsletter-anmeldung-ohne-datei).

Bewerbungs-Funnel sind Angebote ohne Datei mit optionaler Newsletter-Einwilligung, siehe
[APPLICATIONS.md](APPLICATIONS.md); Download- und Newsletter-Bausteine listen sie nicht auf.

## Newsletter-Tausch

Bei „Gegen Newsletter-Anmeldung“ ist die Datei das Dankeschön für die
Newsletter-Anmeldung (`newsletterExchange: true`):

- Das Formular hat ein einziges Pflicht-Häkchen mit dem Newsletter-Text, z. B.
  „Ja, ich melde mich zum Newsletter an und erhalte den Ratgeber als
  Dankeschön.“ Der Datenschutzhinweis steht als Text darunter, ohne eigenes
  Häkchen. Der Button heißt „Anmelden und Link anfordern“.
- Der Server lehnt Anforderungen ohne `newsletter: true` ab
  (`422`, Feld `newsletter`); `consent` ist hier nicht nötig.
- Die Mail sagt zusätzlich, dass die Bestätigung auch für den Newsletter gilt.
  Erst der Download über den Link bestätigt Adresse und Anmeldung
  (Double-Opt-in); danach geht der Kontakt an Hostinger Reach.
- Gespeichert werden wie sonst Newsletter-Text, Datenschutzhinweis und
  Zeitpunkte als Nachweis.

### Anmelden per Button

Optional (`signUpByButton: true`, nur beim Newsletter-Tausch) hat das Formular
kein Häkchen: E-Mail-Feld und Button „Kostenlos anfordern“ stehen nebeneinander,
das Feld trägt den Platzhalter „E-Mail-Adresse“ (das Label bleibt für
Screenreader). Darunter stehen klein der Newsletter-Text, der
Datenschutzhinweis und der Link zur Datenschutzerklärung
(`.download-offer-terms`). Wer absendet, meldet sich an; das Widget schickt
`newsletter: true`, der Server prüft wie sonst. Gespeichert werden dieselben
Texte als Nachweis, bestätigt wird weiter über den Link per E-Mail. Der
Newsletter-Text muss deshalb klar sagen, dass man den Newsletter bekommt, z. B.
„Du bekommst zusätzlich meinen Newsletter. Abmeldung jederzeit möglich.“
Migration `Version20261215090000`.

Rechtlich ist das eine Grauzone (Kopplungsverbot, Art. 7 Abs. 4 DSGVO).
Sicherer ist „Gegen E-Mail-Adresse“ mit freiwilligem Newsletter-Häkchen. Der
Newsletter-Text sollte klar sagen, dass man sich für den Newsletter anmeldet,
was er enthält, dass die Datei das Dankeschön ist und dass Abmelden jederzeit
geht. Das Dashboard weist bei der Auswahl darauf hin.

## Dashboard

Bereich **Funnels** unter `/admin#funnels`, nur mit dem Recht
`manageWebsite` (Administratoren). Aufbau und Bedienung: [DESIGN.md](DESIGN.md),
Funnels: [FUNNELS.md](FUNNELS.md).

- **Liste** (`#funnels`): alle Funnels; darunter „Freie Downloads“, also
  Dateien ohne E-Mail-Adresse (`#funnels/free/new`, `#funnels/free/<id>`).
- **Neuer Funnel** (`#funnels/new`, `/new/file`, `/new/newsletter`).
- **Ein Funnel** (`#funnels/<id>[/<Schritt>]`), Einstellungen unter
  `#funnels/<id>/settings/offer|page|shipping`. „Angebot“ hat Titel,
  Beschreibung, Sprache, Zugang (E-Mail, Newsletter-Tausch, frei),
  Einwilligungstexte, Vorschaubild, Datei (höchstens 50 MB; PDF, ZIP, EPUB,
  Office, ODF, TXT, CSV, MP3, PNG, JPG, per `finfo` geprüft), „Veröffentlicht“
  und Löschen. Eine neue Datei ersetzt die alte. Löschen entfernt die Datei; alte
  Mail-Links enden, Kontakte bleiben mit dem gespeicherten Titel.
- **Kontakte** (`#funnels/contacts` für alle, `#funnels/<id>/contacts` für
  einen Funnel): Filter alle, bestätigt, offen, Newsletter; je 50 Einträge;
  „Als CSV exportieren“ mit dem aktuellen Filter.

Fehlt SMTP oder `WEBSITE_ORIGIN`, warnt der Bereich: Dateien mit E-Mail-Zugang
können dann nicht angefordert werden (`503 download_mail_unavailable`).

## Website einbinden

Das Partial `templates/website/downloads.php` mit `css/downloads.css` und dem
Modul `js/downloads/public.js` einbinden. Es erwartet `$basePath`, `$locale`
und `$escape`. Optional:

- `$downloadsKind = 'newsletter'`: zeigt Newsletter-Anmeldungen statt Downloads.
- `$downloadOffer`: ID einer Datei; dann zeigt der Baustein nur diese.
  Das Dashboard nennt die ID unter dem Formular.
- `$downloadsHeading`: Überschrift (Standard „Downloads“).
- `$privacyUrl`: Link zur Datenschutzerklärung unter jedem Formular.

Der Baustein zeigt Laden, Fehler mit „Erneut versuchen“, Leer und die Liste.
Freie Dateien bekommen einen direkten Link, die anderen das Formular.

Der Mail-Link führt auf `/downloads/confirm#<token>`. Das Token steht im
Fragment und erreicht so weder Server-Logs noch Referrer. Die Seite lädt nur die
Angaben zur Datei; erst ein Klick auf „Datei herunterladen“ lädt sie per POST.
Mail-Scanner, die Links vorab öffnen, bestätigen damit nichts.

## Eigene Seite

Jede Datei kann eine eigene Seite auf der Website bekommen, eine Landingpage nur für
sie (Abschnitt „Eigene Seite“ im Formular). Migration `Version20261217090000`.

- **Pfad frei wählbar**, ohne Sprachpräfix, z. B. `/checkliste-umzug`: Kleinbuchstaben,
  Ziffern und Bindestriche, Abschnitte mit `/`, höchstens 160 Zeichen. Nicht erlaubt sind
  `/`, die Pfade des CMS (`/admin`, `/api`, `/assets`, `/media`, `/downloads` …) und
  Pfade, unter denen schon eine Seite oder ein Beitrag der Website steht. Zwei Dateien
  einer Sprache können sich keinen Pfad teilen. Bei mehreren Sprachen steht das Präfix
  der Sprache der Datei davor (`/de/checkliste-umzug`).
- **Reihenfolge:** Seiten aus `config/website.php` und Beiträge haben Vorrang, danach
  kommen die Download-Seiten. Ein abschließender Schrägstrich leitet mit 301 auf den
  Pfad ohne ihn um.
- **Sichtbar**, solange die Datei veröffentlicht und die Seite eingeschaltet ist; sonst
  404. Ausgeschaltet bleiben Pfad und Texte gespeichert.
- **Texte (alle optional, Klartext):** kleine Überschrift (`eyebrow`, 60), Überschrift
  (`heading`, 160, mehrzeilig; leer: Titel der Datei), Einleitung (`intro`, 1000; leer:
  Beschreibung), „Das steckt drin“ (`contents`, ein Punkt pro Zeile, höchstens 12),
  Hinweis (`facts`, 200), Seitentitel (`title`, 120; leer: Titel der Datei) und
  Seitenbeschreibung (`description`, 300) für Suchmaschinen. Überschrift und
  Einleitung sind die des ersten [Aufhängers](FUNNELS.md#aufhänger); weitere haben
  eine eigene Adresse mit `?h=<Kennung>`.
- **Sitemap:** veröffentlichte Download-Seiten stehen in `sitemap.xml`.

### Vorlage der Website

Die Seite rendert die Vorlage `templates/website/download-page.php` des
Website-Projekts. Ohne sie gibt es keine Download-Seiten, und das Dashboard weist im
Abschnitt darauf hin. Die Vorlage bekommt die üblichen Website-Variablen (`$locale`,
`$basePath`, `$escape`, `$seoTitle`, `$headTags`, `$headLinks`, `$general`,
`$generalContent`, `$websiteRouter` …, `$pageKey` ist `vizyon_download_page`) und
`$downloadPage`: die öffentliche Sicht der Datei (`id`, `title`, `description`,
`preview` …) plus `page` mit `path`, `title`, `description`, `eyebrow`, `heading`,
`intro`, `contents` (Liste) und `facts`, Leerstellen schon mit Titel und Beschreibung
gefüllt, dazu `hook` (Kennung des gezeigten Aufhängers). Das Formular bindet sie wie sonst ein:

```php
<?php $downloadOffer = $downloadPage['id']; require \Vizyon\Core\ApplicationFactory::directory() . '/templates/website/downloads.php'; ?>
```

## Download in Beiträgen und Abschnitten

Ein Textfeld mit `"validation": {"format": "download"}` in `config/cms.json` wird im
Editor eine Auswahlliste der Dateien („Kein Download“, dann Titel · Sprache, Entwürfe
gekennzeichnet). Gespeichert wird die ID; eine gelöschte Datei bleibt als „Gelöschte
oder unbekannte Datei“ wählbar, bis jemand sie ändert. Hat ein Funnel mehrere
[Aufhänger](FUNNELS.md#aufhänger), steht jeder weitere als eigener Eintrag da;
gespeichert wird dann `<id>:<Aufhänger>`. `downloads.php` trennt beides und gibt
den Aufhänger als `data-hook` weiter. Vorlagen, die den Wert selbst auswerten
(etwa aus der Content-API), nehmen den Teil vor dem Doppelpunkt als ID. Dasselbe
Feld in einer [Popup-Vorlage](POPUPS.md#download-im-popup) zeigt das Formular im Popup. Das Template liest den Wert und
übergibt ihn als `$downloadOffer` an den Baustein. Die Liste kommt von
`GET /api/v1/admin/downloads/choices` (Sitzung; Recht `managePosts` oder
`manageWebsite`), nur mit `id`, `title`, `locale` und `published`.

```json
"download": {"type": "text", "label": "Download zum Beitrag", "validation": {"format": "download"}}
```

## Vorschaubild

Jede Datei kann ein optionales Vorschaubild haben, etwa das Cover oder die erste
Seite. Der Website-Baustein zeigt es über dem Titel, mit Breite und Höhe gegen
Layoutsprünge und `loading="lazy"`.

- Upload im Dashboard (JPG, PNG oder WebP) oder als Multipart-Feld `preview`.
  Vizyons Medienverarbeitung optimiert es vor dem Speichern zu WebP (höchstens
  2560 px); andere Dateien lehnt der Server mit `422` (Feld `preview`) ab.
- `previewAlt` (höchstens 200 Zeichen) beschreibt das Bild; leer heißt
  schmückend (`alt=""`). Fehlt das Feld, bleibt der gespeicherte Text.
- Ein neues Bild ersetzt das alte, `removePreview: true` entfernt es. Ersetzte,
  entfernte und mit der Datei gelöschte Bilder löscht Vizyon samt Dateien.
- Öffentlich: `preview` mit `path` (`/media/<id>/file`, mit dem Basispfad der
  Website davor), `width`, `height` und `alt`, sonst `null`.

## API

| Methode und Pfad | Zweck |
| --- | --- |
| `GET /api/v1/downloads?locale=de-DE` | Veröffentlichte Dateien einer Sprache |
| `POST /api/v1/downloads/{id}/requests` | Link anfordern: `email`, `consent: true` (nicht beim Newsletter-Tausch), `newsletter` (Pflicht beim Newsletter-Tausch), `requestId` (32 hex), `website` (Honeypot); `202` mit `sent` und, wenn eingerichtet, `welcome` |
| `GET /api/v1/downloads/links/{token}` | Angaben zum Angebot hinter einem Link; `newsletterOnly`, dann `file: null` |
| `POST /api/v1/downloads/links/{token}` | Datei laden, bestätigt die Adresse; bei `newsletterOnly` JSON `{"data":{"confirmed":true}}` |
| `GET /api/v1/downloads/{id}/file` | Freie Datei laden |
| `GET /api/v1/admin/downloads` | Dateien, Sprachen, Mail-Status, `pages.available` (Session) |
| `GET /api/v1/admin/downloads/choices` | Titel, Sprache und Status aller Dateien für Download-Felder (Session, `managePosts` oder `manageWebsite`) |
| `POST /api/v1/admin/downloads[/{id}]` | Speichern; JSON oder multipart mit `payload`, `file` und `preview` (Bild) (CSRF); `previewAlt` und `removePreview` optional; `newsletterExchange` optional, Standard `false`; `signUpByButton` optional (nur mit `newsletterExchange`), fehlt es, bleibt die gespeicherte Wahl; `reachTags` optional (Liste von Namen), fehlt es, bleiben die gespeicherten Tags (das Dashboard sendet es nicht mehr); `page` optional (`enabled`, `path` und die Texte, siehe „Eigene Seite“), fehlt es, bleibt die gespeicherte Seite; `hooks` und `hookRandom` optional ([FUNNELS.md](FUNNELS.md#aufhänger)) |
| `POST /api/v1/admin/downloads/{id}/delete` | Löschen mit `version` (CSRF) |
| `GET /api/v1/admin/downloads/contacts[/export]` | Kontakte bzw. CSV, Parameter `status`, `offset`; je Kontakt `reach` (`synced`, `pending`, `rejected` oder `null`); optional `offer` (ID eines Angebots, 32 Hex-Zeichen) begrenzt Liste und Export darauf, sonst `422 invalid_offer` |
| `POST /api/v1/admin/downloads/contacts/{id}/delete` | Kontakt löschen (CSRF) |

Die Verwaltungsrouten (`/api/v1/admin/downloads…`) nehmen statt Sitzung und CSRF
auch ein [API-Token](API-TOKENS.md) (`Authorization: Bearer …`, nur über HTTPS) eines Administrators an.

Öffentliche Antworten tragen `Cache-Control: no-store` und
`Referrer-Policy: no-referrer`. Dateien kommen als Anhang mit `nosniff`.
Gleichzeitige Änderungen im Dashboard enden mit `409`.

Angebote tragen `newsletterOnly`; dann ist `file` `null` (auch in
`$downloadPage`). Vorlagen und Clients, die `file` lesen, prüfen das. Beim
Speichern ist `newsletterOnly` optional und nur beim Anlegen wählbar; `welcome`
(`heading`, `text`, `label`, `url`) fehlt: die gespeicherte Angabe bleibt.

## Hostinger Reach (Newsletter)

Vizyon spricht den Newsletter-Dienst nur über die Schnittstelle
`Vizyon\Feature\Mail\Service\NewsletterGateway` an; `HostingerReach` im Mail-Feature ist
die einzige Klasse, die Hostinger kennt, und wird in `src/Feature/Mail/dependencies.php`
eingesetzt. Kontakte stehen immer in Vizyons Datenbank. Ohne `REACH_API_TOKEN` bleiben sie
nur dort; nichts wird übertragen.

Vizyon verschickt nur die Mails mit dem Download-Link (und die Termin-Mails).
Newsletter verschickt Hostinger Reach. Dafür überträgt `vendor/bin/vizyon mail:send`
bei jedem Lauf bis zu 50 Kontakte nach Reach, die

- die Newsletter-Checkbox angehakt und
- ihre Adresse über den Download-Link bestätigt haben.

Wer nur die Datei anfordert, kommt nicht nach Reach. Übertragen werden die
Adresse und als Notiz `Download: <Titel>` (höchstens 75 Zeichen), dazu die Tags
aus `REACH_TAG_UUIDS` und die Tags der Datei (siehe „Tags pro Datei“). Der Nachweis der Einwilligung (Texte, Zeitpunkte) bleibt in
Vizyon. Bei der ersten Einrichtung werden auch ältere bestätigte
Newsletter-Kontakte übertragen.

Einrichtung in der `.env`:

| Variable | Bedeutung |
| --- | --- |
| `REACH_API_TOKEN` | API-Token aus hPanel → Konto → API. Leer: keine Übertragung. |
| `REACH_PROFILE_UUID` | Optional, Reach-Profil (`GET /api/reach/v1/profiles`); leer nutzt das Standardprofil. |
| `REACH_TAG_UUIDS` | Optional, UUIDs vorhandener Reach-Tags, kommagetrennt. |

### Tags pro Datei

Jede Datei kann bis zu 5 Tag-Namen haben (je höchstens 50 Zeichen, im Dashboard
durch Komma getrennt), z. B. „Thema KI-Automatisierung“. Newsletter-Kontakte
dieser Datei bekommen sie in Reach zusätzlich zu `REACH_TAG_UUIDS`. So startet
in Reach eine Automation über das Segment des Tags, etwa eine Themen-Reihe.

- Die Tags stellt man nur in den Einstellungen des Funnels unter „Versand“ ein,
  mit Auswahl der schon vorhandenen, solange der Dienst die Follow-ups
  verschickt. Dort wird außerdem festgelegt, ob Vizyon oder der Dienst die
  Follow-ups verschickt: [FUNNELS.md](FUNNELS.md#wer-die-follow-ups-verschickt).
- Kontakte, die schon übertragen sind, bekommen geänderte Tags nicht
  nachträglich.

- Vizyon sucht die Tags beim Übertragen per Name
  (`POST /api/reach/v1/profiles/{profil}/tags`) und legt fehlende an; Groß- und
  Kleinschreibung zählen nicht. Die UUIDs merkt sich ein Lauf.
- Dafür ist `REACH_PROFILE_UUID` Pflicht. Fehlt es, weist das Dashboard am Feld
  darauf hin, dass Reach mit API-Token und Profil eingerichtet sein muss,
  und der Lauf pausiert beim ersten Kontakt mit Tags mit „Für Tags pro Download
  REACH_PROFILE_UUID setzen.“
- Die Tags kommen aus der Datei zum Zeitpunkt der Übertragung. Ist die Datei bis
  dahin gelöscht, geht der Kontakt ohne ihre Tags an Reach.
- Ob Reach einem schon vorhandenen Kontakt neue Tags hinzufügt, wenn er eine
  zweite Datei anfordert, ist in der Reach-API nicht beschrieben; in Reach
  prüfen.

Ist in Reach das Double-Opt-in eingeschaltet, schickt Reach dem Kontakt nach der
Übertragung zusätzlich eine eigene Bestätigungsmail. Bis zum Klick steht er dort
auf „ausstehend“. Ist es ausgeschaltet, ist der Kontakt sofort aktiv. In beiden
Fällen hat Vizyon die Adresse vorher per Download-Link bestätigt.

Fehler: Ist Reach nicht erreichbar oder lehnt es das Token ab (z. B. `401`,
`429`, `5xx`), pausiert der Lauf und versucht es in der nächsten Minute erneut.
Lehnt Reach eine einzelne Adresse ab (`422`), wird sie nicht erneut versucht,
bis dieselbe Adresse den Newsletter neu anfordert. Die Kontaktliste zeigt in der
Spalte Newsletter „in Reach“, „wird an Reach übertragen“ oder „von Reach
abgelehnt“, sobald ein Token gesetzt ist.

Löschen: Ein Kontakt, der in Vizyon gelöscht wird, bleibt in Reach. Abmeldungen
und Löschanfragen deshalb auch in Reach bearbeiten; Reach verwaltet den
Abmeldelink des Newsletters.

## Schutz vor Missbrauch

- Höchstens 20 Anforderungen je Netzadresse und 3 je Empfänger pro Stunde
  (`429 download_rate_limit`); Zähler unter `var/download-limits`.
- Dieselbe `requestId` verschickt keine zweite Mail; das Formular nutzt sie nach
  `5xx` oder `429` erneut.
- Ein ausgefülltes Honeypot-Feld bekommt eine stille Erfolgsmeldung.
- Tokens: 32 Zufallsbytes, gespeichert wird nur der SHA-256-Hash. Eine neue
  Anforderung derselben Adresse ersetzt den alten Link.
- CSV-Zellen, die mit `= + - @` oder Steuerzeichen beginnen, bekommen ein `'`.

## Speicher, Aufbewahrung und Betrieb

- Dateien liegen außerhalb von `public/` unter `<storage>/downloads`
  (Einstellung `download_directory`), mit zufälligem Namen.
- `vendor/bin/vizyon mail:send` (Cron jede Minute, siehe APPOINTMENTS.md)
  verschickt die Mails und löscht nicht bestätigte Kontakte nach Ablauf der
  7 Tage sowie versendete Download-Mails nach 7 Tagen aus der Outbox.
- Bestätigte Kontakte bleiben, bis der Betreiber sie löscht.
- Voraussetzungen in Produktion: `composer migrate` (inklusive
  `Version20261212090000` für Newsletter-Tausch und Reach-Status), `WEBSITE_ORIGIN`, SMTP
  (`MAIL_SMTP_*`, `MAIL_FROM`), der Cron und für Newsletter `REACH_API_TOKEN`,
  für Tags pro Datei auch `REACH_PROFILE_UUID` (Migrationen `Version20261213090000`
  `Version20261214090000` für das Vorschaubild und `Version20261215090000` für das
  Anmelden per Button, `Version20261217090000` für die eigene Seite).

## Tests

- `composer test:downloads` (`tests/downloads.php`): Verwaltung, Upload-Prüfung,
  Double-Opt-in, Limits, Export, Löschen und Aufbewahrung; `tests/download-reach.php`:
  Übertragung nach Reach nur mit Einwilligung und Bestätigung, einmalig, mit Pause
  bei Dienstfehlern, ohne Wiederholung abgelehnter Adressen und mit den Tags der
  Datei; `tests/download-reach-http.php`: die HTTP-Anbindung gegen einen lokalen
  Ersatz der Reach-API (Tags per Name, Pause ohne Profil);
  `tests/download-preview.php`: Vorschaubild (nur Bilder, Größe und
  Alternativtext, ersetzen, entfernen, löschen ohne Reste);
  `tests/download-pages.php`: eigene Seite (Pfadregeln, Kollisionen, Sprache,
  Umleitung, Entwurf, Sitemap) und die Auswahl für Download-Felder.
- `tests/download-exchange.php` (ebenfalls in `composer test:downloads`):
  Newsletter-Tausch mit Pflicht-Anmeldung, Mailtext und Nachweis.
- `composer test:download-migration`: beide Migrationen gegen das Mapping.
- `tests/downloads-ui.mjs` in `npm test`: Website-Baustein, Formular,
  Link-Seite und Dashboard-Bereich.
