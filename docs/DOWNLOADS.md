# Downloads (Lead-Magnet)

Betreiber laden im Dashboard Dateien hoch (Leitfäden, Checklisten) und
veröffentlichen sie. Besucher bekommen sie über einen Website-Baustein: frei
oder gegen eine bestätigte E-Mail-Adresse. Feature-Ordner:
`src/Feature/Download/`, Migration `Version20261211090000`.

## Entscheidungen

- **Zugang pro Datei:** „E-Mail erforderlich“ (Standard) oder „Frei“.
- **Double-Opt-in:** Der Besucher gibt seine Adresse an und bestätigt den
  Hinweis zur Datenverarbeitung. Er bekommt eine Mail mit einem Link. Erst der
  Download über diesen Link bestätigt die Adresse. Der Link gilt 7 Tage.
- **Newsletter getrennt:** Eine eigene, nicht vorausgewählte Checkbox, nur wenn
  für die Datei ein Newsletter-Text gepflegt ist. Sie zählt erst nach der
  Bestätigung. Versendet wird noch nichts; die Kontakte lassen sich exportieren.
- **Nachweis:** Zu jedem Kontakt werden Hinweistext, Newsletter-Text, Zeitpunkt
  der Anforderung und der Bestätigung gespeichert (Art. 7 Abs. 1 DSGVO).
- **Integration:** Core-Partial plus öffentliche API, wie bei den Kommentaren.
- **Kontakte:** Liste mit Filter und CSV-Export, einzelne Kontakte löschbar.

## Dashboard

Bereich **Downloads** unter `/admin#downloads`, nur mit dem Recht
`manageWebsite` (Administratoren). Zwei Tabs:

- **Dateien** (`#downloads`, `#downloads/new`, `#downloads/<id>`): Liste links,
  Formular rechts. Titel, Beschreibung, Sprache, Zugang, Hinweistext,
  Newsletter-Text, Datei (höchstens 50 MB; PDF, ZIP, EPUB, Office, ODF, TXT,
  CSV, MP3, PNG, JPG, per `finfo` geprüft) und „Veröffentlicht“. Eine neue Datei
  ersetzt die alte. Löschen entfernt die Datei; alte Mail-Links enden, Kontakte
  bleiben mit dem gespeicherten Titel.
- **Kontakte** (`#downloads/contacts`): Filter alle, bestätigt, offen,
  Newsletter; je 50 Einträge; „Als CSV exportieren“ mit dem aktuellen Filter.

Fehlt SMTP oder `WEBSITE_ORIGIN`, warnt der Bereich: Dateien mit E-Mail-Zugang
können dann nicht angefordert werden (`503 download_mail_unavailable`).

## Website einbinden

Das Partial `templates/website/downloads.php` mit `css/downloads.css` und dem
Modul `js/downloads/public.js` einbinden. Es erwartet `$basePath`, `$locale`
und `$escape`. Optional:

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

## API

| Methode und Pfad | Zweck |
| --- | --- |
| `GET /api/v1/downloads?locale=de-DE` | Veröffentlichte Dateien einer Sprache |
| `POST /api/v1/downloads/{id}/requests` | Link anfordern: `email`, `consent: true`, `newsletter`, `requestId` (32 hex), `website` (Honeypot); `202` |
| `GET /api/v1/downloads/links/{token}` | Angaben zur Datei hinter einem Link |
| `POST /api/v1/downloads/links/{token}` | Datei laden, bestätigt die Adresse |
| `GET /api/v1/downloads/{id}/file` | Freie Datei laden |
| `GET /api/v1/admin/downloads` | Dateien, Sprachen, Mail-Status (Session) |
| `POST /api/v1/admin/downloads[/{id}]` | Speichern; JSON oder multipart mit `payload` und `file` (CSRF) |
| `POST /api/v1/admin/downloads/{id}/delete` | Löschen mit `version` (CSRF) |
| `GET /api/v1/admin/downloads/contacts[/export]` | Kontakte bzw. CSV, Parameter `status`, `offset` |
| `POST /api/v1/admin/downloads/contacts/{id}/delete` | Kontakt löschen (CSRF) |

Die Verwaltungsrouten (`/api/v1/admin/downloads…`) nehmen statt Sitzung und CSRF
auch ein [API-Token](API-TOKENS.md) (`Authorization: Bearer …`, nur über HTTPS) eines Administrators an.

Öffentliche Antworten tragen `Cache-Control: no-store` und
`Referrer-Policy: no-referrer`. Dateien kommen als Anhang mit `nosniff`.
Gleichzeitige Änderungen im Dashboard enden mit `409`.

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
- Voraussetzungen in Produktion: `composer migrate`, `WEBSITE_ORIGIN`, SMTP
  (`MAIL_SMTP_*`, `MAIL_FROM`) und der Cron.

## Tests

- `composer test:downloads` (`tests/downloads.php`): Verwaltung, Upload-Prüfung,
  Double-Opt-in, Limits, Export, Löschen und Aufbewahrung.
- `composer test:download-migration`: Migration gegen das Mapping.
- `tests/downloads-ui.mjs` in `npm test`: Website-Baustein, Formular,
  Link-Seite und Dashboard-Bereich.
