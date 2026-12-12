# Termine (Konzept)

Status: Stufe 1 (E-Mail-Versand, Config-Freigabe, Recht), Stufe 2 (Verwaltung
im CMS), Stufe 3 (Buchung, Absage, Buchungsliste), Stufe 4 (Einstellungen,
Erinnerungen, Wochen- und Monatsansicht, Absage mit Begründung, Anonymisierung,
Kennzahlen) und aus Stufe 5 das Kalender-Abo sind umgesetzt. Danach wurden
Öffnungszeiten, Raster, Puffer und Mitarbeiter durch einen festen Wochenplan
ersetzt (Migrationen `Version20261211100000` und `Version20261211110000`).

## Ziel

Besucher der Website buchen Termine selbst. Der Betreiber legt im CMS unter dem
Hauptbereich **Termine** feste Slots je Wochentag an, z. B. „Montag 09:00,
Erstgespräch“. Nur diese Slots sind buchbar, jedes Datum eines Slots genau
einmal. Eine Buchung ist sofort bestätigt; Besucher und Betreiber erhalten eine
E-Mail.

Festgelegt:

1. Buchende sind Besucher der Website ohne CMS-Konto.
2. Verfügbarkeit entsteht aus dem Wochenplan: feste Slots je Wochentag, jeder
   gehört zu einer Terminart. Es gibt keine Öffnungszeiten, kein Raster, keine
   Puffer und keine Mitarbeiter.
3. Jedes Datum eines Slots nimmt genau eine Buchung an.
4. Der Betreiber sperrt ganze Tage oder einzelne Slots an einem Datum (Feiertag,
   Urlaub).
5. Buchungen sind sofort bestätigt, ohne Freigabe.
6. Vizyon hat einen eigenen E-Mail-Versand. Benachrichtigungen gehen an eine
   Adresse des Betreibers.
7. Termine verwalten Administratoren und Redakteure.
8. Pflichtangaben sind Name und E-Mail; Telefon ist optional.
9. Kontaktdaten werden 6 Monate nach dem Termin anonymisiert.
10. Versand über PHPMailer; Wiederholungen und Erinnerungen per Cron.

## Begriffe

| Begriff | Bedeutung |
| --- | --- |
| Terminart | Angebot mit Dauer, z. B. „Beratung, 30 Min“ |
| Slot | Fester wöchentlicher Beginn einer Terminart, z. B. „Montag 09:00, Beratung“ |
| Wochenplan | Alle Slots aller Wochentage |
| Sperre | Ein Datum, an dem der ganze Tag oder ein einzelner Slot nicht buchbar ist |
| Termin | Ein Slot an einem bestimmten Datum, z. B. „Montag, 14.12., 09:00“ |
| Buchung | Gebuchter Termin eines Besuchers |

## Aktivierung

Wie die übrigen Strukturen wird das Modul über die Config freigeschaltet:
`"appointments": { "enabled": true }` in `cms.json`. Ohne Freigabe fehlen Tab,
öffentliche API und Website-Baustein; gespeicherte Daten bleiben erhalten.
Terminarten, Wochenplan und Sperren sind redaktionelle Daten im CMS, keine Config.

## Regeln der Verfügbarkeit

**Terminart:**

- Name und Beschreibung je aktiver Sprache.
- Dauer: 5–480 Minuten; sie bestimmt das Ende jedes Slots dieser Art.
- Vorlaufzeit: Mindestabstand zwischen Buchung und Beginn, z. B. 4 Stunden.
- Buchungsfenster: höchstens so weit im Voraus buchbar, z. B. 60 Tage.
- Ort als Text, z. B. „Praxis“, „Telefon“ oder „Video“.
- Aktiv oder inaktiv, dazu eine Reihenfolge. Die Website zeigt nur aktive
  Terminarten mit mindestens einem Slot.

**Wochenplan:**

- Ein Slot hat Wochentag (Montag bis Sonntag), Beginn (`HH:MM`) und Terminart.
- Es gibt nur einen Betreiber. Slots eines Wochentags dürfen sich daher nicht
  überschneiden, auch nicht über Terminarten hinweg; direkt aufeinander folgende
  Slots sind erlaubt. Ein Slot endet spätestens um Mitternacht.
- Wird die Dauer einer Terminart verlängert, prüft Vizyon den Plan erneut und
  lehnt eine Überschneidung mit `422 appointment_slot_overlap` ab.
- Höchstens 500 Slots, 100 Terminarten und 1000 Sperren.

**Sperren:**

- Je Datum der ganze Tag oder ein Slot, der auf diesen Wochentag fällt; dazu eine
  Notiz (bis 120 Zeichen). Der CMS-Tab zeigt Sperren ab heute.
- Eine Sperre sagt bestehende Buchungen nicht ab; der Betreiber sagt sie bei
  Bedarf in der Buchung ab.

**Freier Termin.** Ein Slot an einem Datum ist buchbar, wenn alle folgenden
Bedingungen gelten:

- Seine Terminart ist aktiv.
- Weder der Tag noch dieser Slot ist an dem Datum gesperrt.
- Es gibt noch keine bestätigte Buchung dieses Slots an diesem Datum. Abgesagte
  Buchungen geben den Termin sofort wieder frei.
- Der Beginn liegt nicht vor `jetzt + Vorlaufzeit` und nicht nach
  `jetzt + Buchungsfenster`.

Wird ein Slot gelöscht, bleiben seine Buchungen bestehen; seine Sperren
verschwinden mit ihm. Wird eine Terminart gelöscht, verschwinden auch ihre Slots.

**Zeitzone.** Wochenplan und Sperren gelten in der Zeitzone aus „Sprache und
Darstellung“ ([GENERAL-PREFERENCES.md](GENERAL-PREFERENCES.md)). Buchungen werden
in UTC gespeichert. Die Berechnung läuft je lokalem Kalendertag, damit die
Zeitumstellung stimmt. Ein Beginn, der in der Umstellungsnacht nicht existiert,
ergibt keinen Termin.

## Buchung durch Besucher

1. Der Besucher wählt eine Terminart, dann Tag und Uhrzeit.
2. Er gibt ein: Name (2–100 Zeichen), E-Mail (Pflicht), Telefon (optional),
   Nachricht (optional, bis 2.000 Zeichen, Klartext) und bestätigt den Hinweis
   zur Datenschutzerklärung.
3. Der Server prüft alles erneut und speichert die Buchung mit dem Status `confirmed`.
4. Die Website zeigt eine Bestätigung. Danach gehen die E-Mails hinaus (siehe unten).

**Keine Doppelbuchung.** Die Buchung läuft in einer Transaktion:

1. Alle Schreibvorgänge des Termin-Moduls sperren dieselbe Zeile
   (`auth_setup_claim`, `SELECT … FOR UPDATE`). Buchungen, Absagen und Änderungen
   im CMS laufen dadurch nacheinander; eine Verklemmung ist ausgeschlossen.
   Das ist bei der erwarteten Last unproblematisch.
2. Innerhalb dieser Sperre prüft Vizyon erneut, ob der Termin frei ist.
3. Erst dann wird gespeichert.

Ist der Termin schon vergeben, antwortet die API mit `409`. Die Website
lädt dann die freien Termine neu und behält die Eingaben.

**Missbrauchsschutz.** Der vorhandene `RateLimiter` begrenzt Buchungen je
Client-Adresse: 5 Versuche pro Stunde (`var/appointment-limits`, gehashte
Zählerdateien). Ein verstecktes Feld fängt einfache Bots ab; die API antwortet
dann wie bei Erfolg, speichert aber nichts. Pro E-Mail-Adresse sind höchstens 3
zukünftige bestätigte Buchungen erlaubt; der Wert ist im Tab Einstellungen
änderbar (1–20). Versuche je Stunde und die 31 Tage je Abfrage bleiben fest
(`BookingPolicy`).

**Absage durch Besucher.** Jede Buchung erhält einen Absage-Token: ein HMAC aus
einem zufälligen Wert je Buchung (`cancelSeed`) und dem privaten Schlüssel der
Installation (`var/secrets/appointment-cancel-key`, beim ersten Bedarf angelegt,
wie das Passwort-Pepper mitsichern). Die Datenbank kennt nur den zufälligen Wert
und den SHA-256-Hash des Tokens; eine Kopie der Datenbank allein kann also nicht
absagen, die Erinnerung kann den Link aber wiederholen. Der Link in der E-Mail
öffnet eine Seite mit ausdrücklicher Bestätigung; ein reines `GET` sagt nicht ab.
Bis zur Absagefrist (Standard 24 Stunden vor Beginn, im Tab Einstellungen 0–168
Stunden) ist eine Absage möglich, danach zeigt die Seite die Kontaktdaten des
Betreibers (`MAIL_FROM_NAME`, `MAIL_FROM`). Umbuchen durch Besucher ist zunächst
„absagen und neu buchen“.

## Verwaltung im CMS

Neuer Hauptbereich **Termine** unter `/admin#appointments`, als Liste mit
Detailansicht wie Popups und Benutzer:

```text
Termine
├── Buchungen [Tab]  – Liste nach Tagen, Filter: Zeitraum, Terminart, Status
│   └── Buchung      – Details, Absagen, Nicht erschienen, interne Notiz
├── Wochenplan [Tab] – Slots je Wochentag, gesperrte Tage und Slots
├── Terminarten [Tab]
│   └── Terminart    – Texte, Dauer, Vorlauf, Fenster, Ort, aktiv
└── Einstellungen [Tab] – Benachrichtigung, Regeln, Absender, Kalender-Abo
```

- Status einer Buchung: `confirmed`, `cancelled_by_customer`, `cancelled_by_staff`
  (vom Betreiber abgesagt) und `no_show`. Abgesagte Buchungen geben ihren Termin
  sofort frei.
- Sagt der Betreiber ab, erhält der Besucher eine E-Mail, auf Wunsch mit Begründung
  (bis 500 Zeichen; sie steht auch im Detail der Buchung).
- Buchungen lassen sich als Liste, Woche (Montag bis Sonntag) oder Monat zeigen.
  Woche und Monat nutzen die volle Breite und blättern mit Zurück, Heute und
  Weiter; ein Tag im Monat öffnet seine Liste, ein Eintrag die Buchung. Am Handy
  bleibt die Tagesliste die Hauptansicht, der Monat zeigt dort nur die Zahl der
  bestätigten Buchungen je Tag.
- Tabs: Buchungen (`#appointments`, Detail `#appointments/bookings/<id>`),
  Wochenplan (`#appointments/plan`), Terminarten
  (`#appointments/types[/id|/new]`) und Einstellungen (`#appointments/settings`).
- Wochenplan: sieben Tage mit ihren Slots („09:00–09:45 · Erstgespräch“, inaktive
  Arten markiert), darunter „Slot hinzufügen“ (Wochentag, Beginn, Terminart) und
  „Tag oder Slot sperren“ (Datum, ganzer Tag oder ein Slot dieses Wochentags,
  Notiz). Löschen und Freigeben fragen nach. Ohne Terminart lässt sich kein Slot
  anlegen.
- Einstellungen: E-Mail für Benachrichtigungen (leer = `MAIL_FROM`), Absagefrist
  (Stunden vor Beginn, 0–168, Standard 24), Erinnerung (Stunden vor Beginn, 0 =
  aus, bis 168, Standard 48), Speicherdauer (Monate nach dem Termin, 1–60,
  Standard 6) und offene Termine je E-Mail-Adresse (1–20, Standard 3). Bis zum
  ersten Speichern gelten die Standardwerte. Absender und SMTP stehen nur zur
  Ansicht da; sie bleiben in der `.env`. Darunter liegt das Kalender-Abo.
- Kennzahlen: Der Bereich „Statistik“ (nur Administratoren) zeigt bei
  freigeschaltetem Modul für denselben Zeitraum einen Abschnitt „Termine“:
  Buchungen, wahrgenommen, anstehend, nicht erschienen, vom Besucher und von uns
  abgesagt, Quote „nicht erschienen“ (bezogen auf vergangene, nicht abgesagte
  Termine) und Absagequote, dazu eine Zeile je Terminart. Gezählt wird nach
  Termintag in der Zeitzone der Website; anonymisierte Buchungen zählen mit.
- Buchungen: Zeitraum (Standard heute und 13 Tage, höchstens 93 Tage),
  Terminart und Status filtern. Im Detail: absagen (der Besucher erhält eine
  E-Mail), „Nicht erschienen“ ab Terminbeginn und zurück, interne Notiz. Fehlt
  SMTP oder `WEBSITE_ORIGIN`, warnt der Tab.
- Der Tab erscheint nur, wenn `cms.json` das Modul freischaltet und das Konto
  `manageAppointments` hat (`/api/v1/dashboard` liefert dafür `appointments`).
- Laden, Fehler mit Wiederholung, leere Ergebnisse und Erfolg sind sichtbar
  ([DESIGN.md](DESIGN.md)).
- Schreibaktionen per Fetch mit CSRF. Eine Versionsnummer verhindert stilles
  Überschreiben.

**Rechte.** Es kommt ein neues Recht `manageAppointments` hinzu:

- Administratoren und Redakteure erhalten es, Moderatoren nicht.
- `UserGroup::description()` muss mitgepflegt werden ([AUTH.md](AUTH.md)).

## E-Mail-Versand

Vizyon versendet bisher keine E-Mails. Der Termin-Kalender führt einen
allgemeinen Versand als eigenes Feature `Mail` ein, den später auch andere
Module nutzen können.

- **Transport:** SMTP mit Zugangsdaten nur in der `.env`, nicht im CMS und nicht
  im Repository: `MAIL_SMTP_HOST`, `MAIL_SMTP_PORT`, `MAIL_SMTP_USER`,
  `MAIL_SMTP_PASSWORD`, `MAIL_SMTP_ENCRYPTION` (`starttls`, `smtps`, `none`),
  `MAIL_FROM` und `MAIL_FROM_NAME`. Ohne Konfiguration
  bleibt das Modul nutzbar, das CMS warnt aber deutlich, dass keine E-Mails
  hinausgehen.
- **Texte:** Betreff und Text jeder Termin-Mail sind unter „Allgemein →
  E-Mail-Texte“ bearbeitbar ([MAIL-TEXTS.md](MAIL-TEXTS.md)); Termindaten,
  Absagelink und Kalenderdatei fügt das CMS selbst hinzu.
- **Bibliothek:** PHPMailer 7 (keine Symfony-Komponente, siehe
  [ARCHITECTURE.md](ARCHITECTURE.md)). Fehlertexte enthalten nie das Passwort.
- **Ausgangsliste (Outbox):** Jede E-Mail wird in derselben Transaktion wie die
  Buchung in die Tabelle `cms_mail_outbox` geschrieben (`MailOutbox::queue()`
  speichert ohne eigenes Flush). Direkt nach dem Commit versucht die Anfrage den
  Versand (`deliverNow()`). Ein Fehler bricht die Buchung nicht ab: Der Eintrag
  bleibt offen und wird nach 1, 5, 15 und 60 Minuten erneut versucht. Nach dem
  fünften Fehlversuch gilt er als fehlgeschlagen und wird im CMS sichtbar
  (ab Stufe 2). Ohne SMTP-Host bleiben E-Mails offen, ohne Versuche zu verbrauchen.
- **Kein Doppelversand:** Wer versendet, übernimmt den Eintrag mit einem
  bedingten UPDATE (`pending` → `sending`); nur ein Prozess gewinnt. Bleibt ein
  Eintrag länger als 15 Minuten in `sending` hängen (Prozess abgebrochen), legt
  `mail:send` ihn zurück. Im seltenen Fall eines Abbruchs nach dem Versand kann
  eine E-Mail daher doppelt ankommen, aber nie verloren gehen.
- **Wiederholungen und Erinnerungen** braucht einen regelmäßigen Aufruf:
  `vendor/bin/vizyon mail:send` per Cron jede Minute. Der Befehl verschickt bis zu
  100 fällige Einträge je Lauf. Danach laufen die Aufgaben anderer Module
  (`MailTask`, Container-Tag `mail.tasks`); das Termin-Modul legt dort
  Erinnerungen an und anonymisiert. Scheitert eine Aufgabe, meldet der Befehl sie
  und endet mit Code 1, die übrigen laufen trotzdem. Eine Dateisperre in
  `var/mail/` beendet parallele Läufe ohne Fehler.
  `mail:send --status` zeigt SMTP-Status und Anzahl je Zustand.

**E-Mails.** An Besucher in der Sprache der Buchung, als Text und als einfaches
HTML. Der Betreiber erhält seine E-Mails an die Adresse aus den Einstellungen,
sonst an `MAIL_FROM`; ist beides leer, entfallen sie.

| Anlass | An | Inhalt |
| --- | --- | --- |
| Buchung | Besucher | Bestätigung, Ort, Absagelink, `.ics`-Anhang |
| Buchung | Betreiber | Neue Buchung mit Kontaktdaten, `.ics` |
| Absage durch Besucher | Betreiber | Hinweis, Termin wieder frei, `.ics` mit `METHOD:CANCEL` |
| Absage durch Betreiber | Besucher | Hinweis, optionale Begründung |
| Erinnerung (Standard 48 h vorher) | Besucher | Erinnerung mit Absagelink, ohne `.ics` |

Die `.ics`-Datei folgt RFC 5545 mit stabiler `UID` je Buchung. Bei einer Absage
geht `METHOD:CANCEL` hinaus, damit Kalenderprogramme den Termin entfernen.

**Erinnerungen.** `mail:send` sucht bestätigte Buchungen, deren Beginn innerhalb
der eingestellten Stunden liegt und die noch keine Erinnerung haben (`remindedAt`),
höchstens 100 je Lauf. Wer erst nach dem Erinnerungszeitpunkt gebucht hat, bekommt
keine (die Bestätigung ist frisch); die Buchung wird trotzdem markiert. Die
Erinnerung wiederholt den Absagelink, solange die Absagefrist noch läuft; sonst,
bei Buchungen von vor Stufe 4 oder nach einem neuen Schlüssel, steht dort der
Hinweis, per Antwort abzusagen. Eine geänderte Einstellung gilt ab dem nächsten
Lauf auch für bestehende Buchungen.

## Kalender-Abo

Der Betreiber kann alle Buchungen als Abo in Google Calendar, Outlook oder
Apple Kalender sehen, nur in diese Richtung (Vizyon → Kalender). Es braucht keine
App-Registrierung bei Google oder Microsoft, kein OAuth und keine API-Schlüssel.

- Im Tab Einstellungen erstellt „Adresse erstellen“ eine geheime Adresse
  `{WEBSITE_ORIGIN}{APP_BASE_PATH}/api/v1/appointments/feeds/{token}.ics`. In Google
  Calendar: „Weitere Kalender“ → „Per URL“. Ohne `WEBSITE_ORIGIN` gibt es keine
  Adresse, denn Kalender brauchen eine absolute URL.
- Der Token entsteht wie der Absage-Token aus einem zufälligen Seed und dem
  Schlüssel in `var/secrets/appointment-cancel-key`, aber mit anderem Zweck; ein
  Absage-Token öffnet kein Abo. Gespeichert werden Seed und Hash in
  `appointment_feed`, in eigener Zeile, damit eine neue Adresse die Version der
  Einstellungen nicht ändert.
- „Neue Adresse erstellen“ ersetzt die Adresse sofort, „Abo beenden“ löscht sie;
  die alte Adresse antwortet dann mit `404`. Ein neuer Schlüssel macht die Adresse
  ungültig.
- Inhalt: bestätigte Buchungen von 30 Tagen zurück bis ein Jahr voraus, höchstens
  2000, im Kalender „Termine“, als `SUMMARY` „Terminart: Name“, dazu Ort und ein
  Link auf die Buchung im CMS. E-Mail, Telefon, Nachricht und Notiz stehen nicht im
  Abo. Abgesagte Buchungen fehlen und verschwinden beim nächsten Abruf aus dem
  Kalender. Die UIDs (`appointment-feed-…@host`) unterscheiden sich von denen der
  E-Mail-Anhänge.
- Antwort mit `text/calendar`, `Cache-Control: no-store` und ohne Sitzung; bei
  abgeschaltetem Modul `404`. Die Hinweise `REFRESH-INTERVAL` und `X-PUBLISHED-TTL`
  bitten um stündlichen Abruf, doch Google lädt abonnierte Kalender nur alle paar
  Stunden neu und lässt sich nicht beschleunigen. Neue Buchungen erfährt der
  Betreiber sofort aus der E-Mail mit `.ics`.

## Website-Anbindung

Nach dem Muster der Kommentare ([COMMENTS.md](COMMENTS.md)): das Core-Partial
`templates/website/appointments.php` an der gewünschten Stelle einbinden, dazu
`css/appointment-booking.css` und `js/appointments/public.js` (als Modul). Das
Modul startet `[data-public-appointments]` selbst. Das Partial erwartet
`$basePath`, `$locale` und `$escape`; optional `$privacyUrl` (Link zur
Datenschutzerklärung) und `$appointmentService` (ID einer Terminart, die
vorausgewählt wird). Beim Composer-Paket liegen die Assets unter `/assets/vizyon`,
im Core-Checkout unter `/assets`. Die Website-Styles nutzen die Variablen aus
`theme.css`.

PHP-Websites lesen Terminarten über den Vertrag `Vizyon\Api\PublishedAppointments`
aus dem Container: `enabled()` und `services($locale)` (aktive Terminarten mit
mindestens einem Slot: `id`, `name`, `description`, `duration`).
Der Ort gehört nicht dazu (siehe unten).

Das Widget führt in drei Schritten durch Terminart, Tag und Uhrzeit (7 Tage je
Ansicht, Zeiten in der Zeitzone der Website) und Angaben. Laden, Fehler mit
Wiederholung, „nichts frei“ und Erfolg sind sichtbar. Ist ein Termin
inzwischen vergeben, lädt es die freien Zeiten neu und behält die Eingaben.

**Absageseite.** `GET /appointments/cancel` liefert eine eigenständige Seite
(`templates/website/appointment-cancel.php`, `js/appointments/cancel.js`,
`noindex`, `no-referrer`). Der Token steht im Fragment
(`/appointments/cancel#<token>`), erreicht also nie Server-Logs, und geht nur an die
API. Den Link in der E-Mail baut Vizyon ausschließlich aus `WEBSITE_ORIGIN` und
`APP_BASE_PATH`, nie aus Request-Headern. Ohne `WEBSITE_ORIGIN` enthält die
Bestätigung statt des Links den Hinweis, per Antwort abzusagen.

Öffentliche API, ohne Sitzung, ohne Cookie, immer `no-store`:

| Methode und Pfad | Zweck |
| --- | --- |
| `GET /api/v1/appointments/services?locale=` | `{services, timezone}`: aktive Terminarten mit mindestens einem Slot (`id`, `name`, `description`, `duration`), Texte mit Rückfall auf die Standardsprache |
| `GET /api/v1/appointments/slots?service=&from=&to=` | `{days: [{date, slots: [{start, startsAt}]}]}`: freie Termine der Terminart, Datum `YYYY-MM-DD`, höchstens 31 Tage je Abfrage |
| `POST /api/v1/appointments/bookings` | Buchen (nur JSON); `start` muss ein freier Termin sein; `201`, `409 appointment_slot_taken`, `422` bei ungültigen Eingaben oder zu vielen offenen Terminen (`appointment_email_limit`), `429` beim Limit |
| `GET /api/v1/appointments/bookings/cancel/{token}` | `{booking, cancellable, deadline, contact}` für die Absageseite |
| `POST /api/v1/appointments/bookings/cancel/{token}` | Absagen; wiederholt ohne Wirkung, nach der Frist `409 appointment_cancel_closed` |
| `GET /api/v1/appointments/feeds/{token}.ics` | Kalender-Abo des Betreibers (siehe [Kalender-Abo](#kalender-abo)); unbekannte Tokens `404 appointment_feed_not_found` |

Der Buchungs-Body: `service`, `start` (lokale Zeit `YYYY-MM-DDTHH:MM`), `name`,
`email`, `phone`, `message`, `privacy: true`, `website` (verstecktes Feld, leer),
`locale` und optional `requestId` (32 Hex-Zeichen). Eine wiederholte `requestId`
liefert dieselbe Buchung, ohne eine zweite anzulegen oder erneut zu mailen.
Antwort: `{booking: {service, location, status, start, end, timezone}, mail}`.
Ohne freigeschaltetes Modul antworten alle Routen mit `404 appointments_disabled`.

**Ort nur für Gebuchte.** Der Ort einer Terminart, etwa ein Raum oder der Link zu
einem Videocall, steht nicht in der Liste der Terminarten, weder in der API noch im
Widget noch in `PublishedAppointments`. Er erreicht nur, wer gebucht hat: in der
Antwort auf die Buchung, in Bestätigung, Erinnerung und `.ics`-Datei, auf der
Absageseite (nur mit Token) und im Kalender-Abo des Betreibers.

Die öffentliche API gibt nie die Benachrichtigungsadresse, andere Buchungen
oder interne Notizen heraus.

## Datenmodell

Tabellen mit dem üblichen Präfix ([TABLE-PREFIX.md](TABLE-PREFIX.md)):

- `appointment_type`: Terminart mit Dauer, Vorlauf, Fenster, Ort, aktiv,
  Reihenfolge, Version. Name und Beschreibung je Sprache als JSON-Spalte `texts`
  (`{"de-DE": {"name", "description"}}`); Pflicht ist nur der Name in der
  Standardsprache.
- `appointment_slot`: Slot des Wochenplans mit `type_id` (`ON DELETE CASCADE`),
  Wochentag 1–7 und `startMinute` (Minuten ab lokaler Mitternacht), eindeutig je
  (`type_id`, Wochentag, Beginn).
- `appointment_closure`: Sperre mit Datum `day`, optional `slot_id`
  (`ON DELETE CASCADE`, leer = ganzer Tag) und Notiz.
- `appointment_booking`: `type_id` und `slot_id` (beide `ON DELETE SET NULL`),
  dazu Name der Terminart und Ort als Kopie; `startsAt`/`endsAt` in UTC, Status,
  Name, E-Mail, Telefon, Nachricht, Sprache, Hash des Absage-Tokens (eindeutig),
  `requestId` (eindeutig, optional), interne Notiz, `cancelSeed`, `cancelReason`,
  `remindedAt`, `anonymizedAt`, Zeitstempel, Version. Indizes auf `slot_id`,
  `startsAt`, `email` und (`anonymizedAt`, `endsAt`). Eine bestätigte Buchung mit
  `slot_id` und `startsAt` belegt diesen Termin.
- `appointment_feed`: eine Zeile (`id = 1`) mit Seed, Hash des Abo-Tokens
  (eindeutig) und `createdAt`.
- `appointment_settings`: eine Zeile (`id = 1`) mit Benachrichtigungsadresse
  `notifyEmail`, Absagefrist, Erinnerung, Speicherdauer, Limit je Adresse,
  `updatedAt` und Version; fehlt sie, gelten die Standardwerte.
- `cms_mail_outbox`: Anlass, Empfänger, Sprache, Inhalt, Status, Versuche,
  `send_after`, letzter Fehler.

Dauer, Ort und Name der Terminart werden bei der Buchung übernommen. So ändern
spätere Änderungen an Terminart oder Plan bestehende Buchungen nicht.

**Umstellung auf den Wochenplan.** `Version20261211100000` entfernt Mitarbeiter,
Puffer und Raster aus Buchungen und Terminarten und ergänzt `notifyEmail`.
`Version20261211110000` legt `appointment_slot`, `appointment_closure` und
`appointment_feed` an, ergänzt `slot_id` und löscht `appointment_staff`,
`appointment_staff_type`, `appointment_staff_feed`, `appointment_absence`,
`appointment_opening_hours` und `appointment_exception`. Bestehende Buchungen
bleiben ohne Slot erhalten; Öffnungszeiten werden nicht in Slots umgewandelt,
der Wochenplan ist danach neu anzulegen. Beide Migrationen sind nicht umkehrbar.

## Datenschutz

- Nur Name, E-Mail und optional Telefon und Nachricht. Keine Gesundheitsdaten:
  Das Formular weist darauf hin, keine sensiblen Angaben zu machen.
- Der Website-Betreiber muss die Terminbuchung in seiner Datenschutzerklärung
  nennen. Da Vizyon selbst gehostet ist, gibt es keinen Drittanbieter für die
  Buchung, wohl aber für den SMTP-Versand.
- **Speicherdauer:** Standard 6 Monate nach dem Termin, in den Einstellungen änderbar.
  Danach anonymisiert `mail:send` die Kontaktdaten: Name, E-Mail, Telefon,
  Nachricht, interne Notiz, Absagegrund, `requestId` und `cancelSeed` werden
  geleert, `anonymizedAt` gesetzt. Zeit, Terminart und Status
  bleiben für die Statistik erhalten. Zugleich löscht der Lauf versendete und
  fehlgeschlagene Termin-E-Mails (`appointment.*`) der Ausgangsliste, die vor
  diesem Zeitpunkt entstanden sind. Die Anonymisierung läuft auch bei
  abgeschaltetem Modul.
- Die Daten erscheinen nicht in Logs. Die Absage-Tokens werden nur als Hash gespeichert.
- Das Kalender-Abo enthält Terminart, Zeit, Ort und Namen der Besucher, aber keine
  Kontaktdaten. Wer die Adresse kennt, sieht diese Termine; Google, Microsoft oder
  Apple speichern sie im Kalender des Betreibers. Der Betreiber nennt das in
  seiner Datenschutzerklärung, wenn er das Abo nutzt.

## Umsetzung in Stufen

1. **Grundlage (umgesetzt):** Feature `Mail` mit Outbox, SMTP und `mail:send`,
   Config-Freigabe, Recht `manageAppointments`, Migration der Outbox. Die
   Termin-Tabellen kommen mit den Entities in Stufe 2.
2. **Verwaltung (umgesetzt):** Terminarten und Regeln im CMS, Migration
   `Version20261207090000`, CMS-API (siehe unten).
3. **Buchung (umgesetzt):** Berechnung der Termine, öffentliche API,
   Website-Baustein, Bestätigungs-E-Mails mit `.ics`, Absage-Link, Buchungsliste
   im CMS, Migration `Version20261208090000`.
4. **Ausbau (umgesetzt):** Tab Einstellungen, Erinnerungen, Wochen- und
   Monatsansicht, Absage mit Begründung, Anonymisierung, Kennzahlen in der
   Statistik, Migration `Version20261209090000`.
5. **Kalender und mehr:** Kalender-Abo (umgesetzt, Migration
   `Version20261210090000`). Später: belegte Zeiten aus Google oder Outlook
   übernehmen, Bezahlung, Gruppentermine.
6. **Wochenplan (umgesetzt):** Feste Slots statt Öffnungszeiten, Raster, Puffer
   und Mitarbeiter; Sperren je Datum; Benachrichtigung an eine Adresse; ein
   Kalender-Abo für alle Buchungen. Migrationen `Version20261211100000` und
   `Version20261211110000`.

## CMS-API

Alle Routen liegen unter `/api/v1/admin/appointments`, brauchen eine Sitzung mit
`manageAppointments` und das freigeschaltete Modul (sonst `403` bzw. `404`).
Schreibende Routen sind `POST` mit CSRF-Token und antworten mit dem vollständigen
neuen Stand, wie `GET`. Statt Sitzung und CSRF genügt ein [API-Token](API-TOKENS.md) (`Authorization: Bearer …`, nur über HTTPS);
es hat die Rechte seines Benutzers, also auch Redakteure, nicht Moderatoren.

| Route | Zweck |
| --- | --- |
| `GET ''` | Zeitzone, Sprachen, Terminarten, `slots` (`{id, weekday, start, typeId}`), `closures` ab heute (`{id, date, slotId, note}`), `settings` (Regeln, `notifyEmail`, `version`, `sender`, `mailConfigured`, `cancelLinks`) und `feedUrl` (oder `null`) |
| `POST /settings` | `{version, notifyEmail, cancelHours, reminderHours, retentionMonths, openPerEmail}` speichern; `version` ist vor dem ersten Speichern `0` |
| `POST /slots`, `POST /slots/{id}/delete` | Slot `{weekday, start, typeId}` anlegen oder löschen; Überschneidung `422 appointment_slot_overlap`, doppelter Slot `422` am Feld `start` |
| `POST /closures`, `POST /closures/{id}/delete` | Sperre `{date, slotId, note}` anlegen (`slotId: null` = ganzer Tag) oder aufheben |
| `POST /types`, `POST /types/{id}`, `POST /types/{id}/delete` | Terminart anlegen, ändern (mit `version`) oder samt Slots löschen |
| `POST /feed`, `POST /feed/delete` | Kalender-Adresse erstellen oder ersetzen bzw. löschen (ohne `version`); ohne `WEBSITE_ORIGIN` `422 appointment_origin_missing` |

- Eine veraltete `version` ergibt `409 appointment_conflict`; ungültige Felder
  ergeben `422` mit `error.fields`; ein gelöschter Slot oder eine gelöschte Sperre
  `404 appointment_plan_not_found`.
- Schreibvorgänge laufen in einer Transaktion mit Sperre auf der Installationszeile,
  damit gleichzeitige Änderungen nicht verloren gehen.

## CMS-API für Buchungen

Ebenfalls unter `/api/v1/admin/appointments`, mit Sitzung und `manageAppointments`:

| Route | Zweck |
| --- | --- |
| `GET /bookings?from=&to=&type=&status=` | Buchungen nach Beginn, dazu Filterlisten und `mail: {configured, cancelLinks}` |
| `GET /bookings/{id}` | `{booking, cancelHours}` |
| `GET /bookings/metrics?from=&to=` | Kennzahlen nach Termintag (höchstens 366 Tage): `summary` und `types` mit `total`, `held`, `upcoming`, `noShow`, `cancelledByCustomer`, `cancelledByStaff`, `noShowRate`, `cancellationRate` |
| `POST /bookings/{id}/cancel` | Absagen (`cancelled_by_staff`), optional `{version, reason}` (bis 500 Zeichen, geht an den Besucher) |
| `POST /bookings/{id}/no-show`, `/confirm` | Nicht erschienen (ab Beginn), wieder bestätigen |
| `POST /bookings/{id}/note` | Interne Notiz `{version, note}` (bis 2.000 Zeichen) |

Alle Aktionen verlangen `version`; eine veraltete ergibt `409 appointment_conflict`,
eine Aktion, die nicht zum Status passt, `409 appointment_action_unavailable`.

## Tests

- `tests/appointment-slots.php`: nur Slots des Plans, ein Termin je Datum,
  derselbe Slot eine Woche später frei, Zeiten außerhalb des Plans abgelehnt,
  gesperrte Tage und Slots, Sommer- und Winterzeit, Vorlauf, Fenster,
  Überschneidungen und Ende vor Mitternacht.
- `tests/appointments.php`: CMS-API mit Rechten, Validierung, Konflikten,
  Terminarten, Slots, Überschneidung bei längerer Dauer, Sperren und Löschen.
- `tests/appointment-bookings.php`: öffentliche API, Bot-Feld, Limits, E-Mails mit
  `.ics` an Besucher und Benachrichtigungsadresse, `409` für einen vergebenen
  Termin, gesperrte Tage, Absage gibt den Termin frei, CMS-Aktionen.
- `tests/appointment-booking-race.php`: vier parallele Buchungen desselben Termins
  auf MariaDB ergeben genau eine Buchung und dreimal `409`; braucht
  `TEST_DATABASE_URL`.
- `tests/appointment-reminders.php`: Einstellungen, Absagefrist und Limit,
  Erinnerungen, Absage mit Begründung, Kennzahlen, Anonymisierung samt
  Ausgangsliste.
- `tests/appointment-feeds.php`: Kalender-Abo ohne Versionswechsel, Inhalt und
  Escaping, keine Kontaktdaten, Absagen verschwinden, Absage-Token öffnet kein
  Abo, neue Adresse ersetzt die alte, Modul aus, Zeitraum.
- `tests/appointments-migration.php`: Migrationen passen zum Mapping, sind
  wiederaufnehmbar, entfernen die alten Tabellen und sind nicht umkehrbar.
- `tests/appointments-ui.mjs`: Zustände, Wochenplan, Sperren, Terminarten,
  Buchungen mit Woche und Monat, Einstellungen und Kalender-Abo;
  `tests/appointment-booking-ui.mjs`: Website-Widget und Absageseite;
  Kennzahlen in `tests/statistics-ui.mjs`; Aufgaben in `tests/mail-outbox.php`.
