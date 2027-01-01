# Downloads (Dateien)

Dieses Dokument beschreibt die Dateien: Ablage, Auslieferung und freie Downloads.
Alles, was ein Funnel ist (Zugang gegen E-Mail-Adresse oder Newsletter, Kontakte,
Double-Opt-in, eigene Seite, Reach), steht in [FUNNELS.md](FUNNELS.md).
`src/Feature/Download/` kennt nur Dateien; ein freier Download ist technisch ein
Funnel mit `requiresEmail: false` (Entität `Funnel`, Tabelle `cms_funnels`) und
wird über dieselben Verwaltungsrouten gepflegt.

## Entscheidungen

- **Zugang pro Datei:** „Gegen E-Mail-Adresse“ (Standard), „Gegen
  Newsletter-Anmeldung“ oder „Frei“. Nur „Frei“ ist kein Funnel.
- **Integration:** Core-Partial plus öffentliche API, wie bei den Kommentaren.

## Dashboard

Freie Downloads stehen unter der Liste der Funnels (`/admin#funnels`, Recht
`manageWebsite`): `#funnels/free/new` und `#funnels/free/<id>`. Titel,
Beschreibung, Sprache, Vorschaubild, Datei (höchstens 50 MB; PDF, ZIP, EPUB,
Office, ODF, TXT, CSV, MP3, PNG, JPG, per `finfo` geprüft), „Veröffentlicht“ und
Löschen. Eine neue Datei ersetzt die alte, Löschen entfernt sie.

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
`GET /api/v1/admin/funnels/choices` (Sitzung; Recht `managePosts` oder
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
| `GET /api/v1/downloads/{id}/file` | Freie Datei laden |
| `GET /api/v1/admin/funnels/settings` | Alle Funnels und freien Downloads mit Einstellungen, Sprachen, Mail-Status (Session) |
| `GET /api/v1/admin/funnels/choices` | Titel, Sprache und Status für Download-Felder (Session, `managePosts` oder `manageWebsite`) |

Anlegen, Ändern und Löschen: [FUNNELS.md](FUNNELS.md#api).

## Speicher und Betrieb

- Dateien liegen außerhalb von `public/` unter `<storage>/downloads`
  (Einstellung `download_directory`), mit zufälligem Namen.
- Aufbewahrung der Kontakte, Cron und SMTP: [FUNNELS.md](FUNNELS.md).

## Tests

- `composer test:funnel-signup`: Verwaltung, Upload-Prüfung, Auslieferung, Vorschaubild
  (`tests/funnel-preview.php`) sowie die Funnel-Tests rund um Dateien.
- `composer test:funnel-migration`: die Migrationen bis zur Umbenennung; die
  Umbenennung selbst prüft `tests/funnel-rename-migration.php`.
