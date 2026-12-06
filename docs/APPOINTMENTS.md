# Termine (Konzept)

Status: Stufe 1 (E-Mail-Versand, Config-Freigabe, Recht), Stufe 2 (Verwaltung
im CMS), Stufe 3 (Buchung, Absage, Buchungsliste) und Stufe 4 (Einstellungen,
Erinnerungen, Wochen- und Monatsansicht, Absage mit Begründung, Anonymisierung,
Kennzahlen) sind umgesetzt. Aus Stufe 5 ist das Kalender-Abo umgesetzt; der Rest
ist Konzept.

## Ziel

Besucher der Website buchen Termine selbst. Der Betreiber legt im CMS unter dem
neuen Hauptbereich **Termine** fest, welche Terminarten es gibt, wer sie anbietet
und wann. Vizyon berechnet daraus freie Zeitfenster. Eine Buchung ist sofort
bestätigt; Besucher und Mitarbeiter erhalten eine E-Mail.

Festgelegt:

1. Buchende sind Besucher der Website ohne CMS-Konto.
2. Verfügbarkeit entsteht aus Regeln (Öffnungszeiten und Ausnahmen), nicht aus
   einzeln angelegten Terminen.
3. Buchungen sind sofort bestätigt, ohne Freigabe.
4. Vizyon erhält einen eigenen E-Mail-Versand.
5. Mehrere Mitarbeiter, jeweils mit eigenen Terminarten.
6. Besucher wählen keinen Mitarbeiter, sondern nur ein freies Zeitfenster.
   Vizyon teilt die Buchung einem freien Mitarbeiter zu.
7. Termine verwalten Administratoren und Redakteure.
8. Pflichtangaben sind Name und E-Mail; Telefon ist optional.
9. Kontaktdaten werden 6 Monate nach dem Termin anonymisiert.
10. Versand über PHPMailer; Wiederholungen und Erinnerungen per Cron.
11. Es gibt gemeinsame Öffnungszeiten für alle. Mitarbeiter haben keine eigenen
    Arbeitszeiten; jeder verfügbare Mitarbeiter ist ein Platz.
12. Abwesenheiten je Mitarbeiter (Urlaub, Krankheit) nehmen seinen Platz heraus.

## Begriffe

| Begriff | Bedeutung |
| --- | --- |
| Terminart | Angebot mit Dauer, z. B. „Beratung, 30 Min“ |
| Mitarbeiter | Person, die Termine annimmt; kein CMS-Konto nötig |
| Öffnungszeiten | Gemeinsame wiederkehrende Zeiten je Wochentag, gültig für alle |
| Ausnahme | Abweichung der Öffnungszeiten an einem Datum: geschlossen oder zusätzlich geöffnet |
| Abwesenheit | Zeitraum, in dem ein einzelner Mitarbeiter keinen Platz stellt (Urlaub, Krankheit) |
| Platz | Ein verfügbarer Mitarbeiter zu einer Zeit |
| Zeitfenster | Berechneter Beginn für eine Terminart, an dem noch ein Platz frei ist |
| Buchung | Gebuchter Termin eines Besuchers |

## Aktivierung

Wie die übrigen Strukturen wird das Modul über die Config freigeschaltet:
`"appointments": { "enabled": true }` in `cms.json`. Ohne Freigabe fehlen Tab,
öffentliche API und Website-Baustein; gespeicherte Daten bleiben erhalten.
Terminarten, Mitarbeiter und Öffnungszeiten sind redaktionelle Daten im CMS, keine Config.

## Regeln der Verfügbarkeit

**Terminart:**

- Name und Beschreibung je aktiver Sprache.
- Dauer: 5–480 Minuten.
- Pufferzeit davor und danach: je 0–120 Minuten.
- Raster der Startzeiten, z. B. alle 15 Minuten.
- Vorlaufzeit: Mindestabstand zwischen Buchung und Beginn, z. B. 4 Stunden.
- Buchungsfenster: höchstens so weit im Voraus buchbar, z. B. 60 Tage.
- Ort als Text, z. B. „Praxis“, „Telefon“ oder „Video“.
- Aktiv oder inaktiv, dazu eine Reihenfolge.

**Öffnungszeiten (global):**

- Je Wochentag beliebig viele Zeiträume, z. B. Mo–Fr 9–12 und 13–17 Uhr.
- Ausnahmen je Datum: ganztägig geschlossen, Zeitraum geschlossen oder
  zusätzlicher Zeitraum (Feiertag, Betriebsurlaub, langer Samstag).
- Gelten für alle Mitarbeiter und alle Terminarten.

**Mitarbeiter:**

- Name, E-Mail für Benachrichtigungen, aktiv oder inaktiv.
- Optional mit einem CMS-Benutzer verknüpft.
- Bietet eine oder mehrere Terminarten an.
- Keine eigenen Arbeitszeiten. Ein aktiver Mitarbeiter stellt während der
  gesamten Öffnungszeit einen Platz.
- Abwesenheiten (von–bis, ganztägig oder stundenweise) nehmen seinen Platz in
  diesem Zeitraum heraus.
- Optional: höchstens N Buchungen pro Tag.

**Berechnung eines Zeitfensters.** Ein Beginn `t` ist frei, wenn alle folgenden
Bedingungen gelten:

- `t` liegt auf dem Raster.
- Der Zeitraum von `t − Puffer davor` bis `t + Dauer + Puffer danach` liegt
  vollständig in den Öffnungszeiten dieses Tages, nach Anwendung der Ausnahmen.
- `t` liegt nicht vor `jetzt + Vorlaufzeit` und nicht nach `jetzt + Buchungsfenster`.
- Mindestens ein Platz ist frei: ein aktiver Mitarbeiter mit dieser Terminart,
  der in diesem Zeitraum nicht abwesend ist, keine überschneidende bestätigte
  Buchung hat (deren Puffer eingerechnet) und sein Tageslimit nicht erreicht hat.

Die Zahl der freien Plätze ist also die Zahl solcher Mitarbeiter. Der Besucher
wählt keinen Mitarbeiter und sieht die Zahl der Plätze nicht. Die Buchung erhält den freien
Mitarbeiter mit den wenigsten Buchungen an diesem Tag, bei Gleichstand den mit
der kleinsten ID. Der Name des Mitarbeiters steht danach in der Bestätigung.

**Zeitzone.** Öffnungszeiten, Ausnahmen und Abwesenheiten gelten in der Zeitzone aus „Sprache und
Darstellung“ ([GENERAL-PREFERENCES.md](GENERAL-PREFERENCES.md)). Buchungen werden
in UTC gespeichert. Die Berechnung läuft je lokalem Kalendertag, damit die
Zeitumstellung stimmt. Ein Zeitraum, der in der Umstellungsnacht nicht existiert,
ergibt keine Zeitfenster. Ein Zeitraum, den es dort doppelt gibt, ergibt keine
doppelten Zeitfenster.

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
   Das ist strenger als eine Sperre je Mitarbeiter und bei der erwarteten Last
   unproblematisch.
2. Innerhalb dieser Sperre werden Zeitfenster und freier Mitarbeiter neu bestimmt.
3. Erst dann wird gespeichert.

Ist kein Mitarbeiter mehr frei, antwortet die API mit `409`. Die Website
lädt dann die freien Zeitfenster neu und behält die Eingaben.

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
├── Buchungen [Tab]  – Liste nach Tagen, Filter: Zeitraum, Mitarbeiter, Terminart, Status
│   └── Buchung      – Details, Absagen, Nicht erschienen, interne Notiz
├── Öffnungszeiten [Tab] – Wochenzeiten und Ausnahmen für alle
├── Terminarten [Tab]
│   └── Terminart    – Dauer, Puffer, Raster, Vorlauf, Fenster, Mitarbeiter
├── Mitarbeiter [Tab]
│   └── Mitarbeiter  – Kontakt, Terminarten, Abwesenheiten, Tageslimit, Kalender-Abo
└── Einstellungen [Tab] – Absender, Erinnerung, Absagefrist, Speicherdauer
```

- Status einer Buchung: `confirmed`, `cancelled_by_customer`, `cancelled_by_staff`
  und `no_show`. Abgesagte Buchungen geben ihr Zeitfenster sofort frei.
- Buchungen lassen sich im CMS einem anderen freien Mitarbeiter zuweisen.
- Sagt der Betreiber ab, erhält der Besucher eine E-Mail, auf Wunsch mit Begründung
  (bis 500 Zeichen; sie steht auch im Detail der Buchung).
- Buchungen lassen sich als Liste, Woche (Montag bis Sonntag) oder Monat zeigen.
  Woche und Monat nutzen die volle Breite und blättern mit Zurück, Heute und
  Weiter; ein Tag im Monat öffnet seine Liste, ein Eintrag die Buchung. Am Handy
  bleibt die Tagesliste die Hauptansicht, der Monat zeigt dort nur die Zahl der
  bestätigten Buchungen je Tag.
- Umgesetzt sind die Tabs Buchungen (`#appointments`, Detail
  `#appointments/bookings/<id>`), Öffnungszeiten (`#appointments/hours`),
  Terminarten (`#appointments/types[/id|/new]`), Mitarbeiter
  (`#appointments/staff[/id|/new]`) und Einstellungen (`#appointments/settings`).
- Einstellungen: Absagefrist (Stunden vor Beginn, 0–168, Standard 24),
  Erinnerung (Stunden vor Beginn, 0 = aus, bis 168, Standard 48), Speicherdauer
  (Monate nach dem Termin, 1–60, Standard 6) und offene Termine je E-Mail-Adresse
  (1–20, Standard 3). Bis zum ersten Speichern gelten die Standardwerte. Absender
  und SMTP stehen nur zur Ansicht da; sie bleiben in der `.env`.
- Kennzahlen: Der Bereich „Statistik“ (nur Administratoren) zeigt bei
  freigeschaltetem Modul für denselben Zeitraum einen Abschnitt „Termine“:
  Buchungen, wahrgenommen, anstehend, nicht erschienen, vom Besucher und von uns
  abgesagt, Quote „nicht erschienen“ (bezogen auf vergangene, nicht abgesagte
  Termine) und Absagequote, dazu eine Zeile je Terminart. Gezählt wird nach
  Termintag in der Zeitzone der Website; anonymisierte Buchungen zählen mit.
- Buchungen: Zeitraum (Standard heute und 13 Tage, höchstens 93 Tage),
  Mitarbeiter, Terminart und Status filtern. Im Detail: absagen (der Besucher
  erhält eine E-Mail), „Nicht erschienen“ ab Terminbeginn und zurück, interne
  Notiz, einem anderen freien Mitarbeiter zuweisen (beide Mitarbeiter erhalten
  eine E-Mail mit `.ics`). Fehlt SMTP oder `WEBSITE_ORIGIN`, warnt der Tab.
- Der Tab erscheint nur, wenn `cms.json` das Modul freischaltet und das Konto
  `manageAppointments` hat (`/api/v1/dashboard` liefert dafür `appointments`).
- Ende „00:00“ in einem Uhrzeitfeld bedeutet Mitternacht und wird als `24:00`
  gespeichert. Ganztägige Abwesenheiten werden als `00:00` bis `00:00` des Folgetags
  gespeichert, die Liste zeigt sie als ganze Tage.
- Laden, Fehler mit Wiederholung, leere Ergebnisse und Erfolg sind sichtbar
  ([DESIGN.md](DESIGN.md)).
- Schreibaktionen per Fetch mit CSRF. Eine Versionsnummer verhindert stilles
  Überschreiben.

**Rechte.** Es kommt ein neues Recht `manageAppointments` hinzu:

- Administratoren und Redakteure erhalten es, Moderatoren nicht.
- Ein mit einem Mitarbeiter verknüpfter Benutzer sieht in einer späteren Stufe
  nur seine eigenen Buchungen.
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

**E-Mails.** Alle in der Sprache der Buchung, als Text und als einfaches HTML:

| Anlass | An | Inhalt |
| --- | --- | --- |
| Buchung | Besucher | Bestätigung, Ort, Absagelink, `.ics`-Anhang |
| Buchung | Mitarbeiter | Neue Buchung mit Kontaktdaten, `.ics` |
| Absage durch Besucher | Mitarbeiter | Hinweis, Zeitfenster wieder frei |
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

Jeder Mitarbeiter kann seine Buchungen als Abo in Google Calendar, Outlook oder
Apple Kalender sehen, nur in diese Richtung (Vizyon → Kalender). Es braucht keine
App-Registrierung bei Google oder Microsoft, kein OAuth und keine API-Schlüssel.

- Im Detail des Mitarbeiters erstellt „Adresse erstellen“ eine geheime Adresse
  `{WEBSITE_ORIGIN}{APP_BASE_PATH}/api/v1/appointments/feeds/{token}.ics`. In Google
  Calendar: „Weitere Kalender“ → „Per URL“. Ohne `WEBSITE_ORIGIN` gibt es keine
  Adresse, denn Kalender brauchen eine absolute URL.
- Der Token entsteht wie der Absage-Token aus einem zufälligen Seed und dem
  Schlüssel in `var/secrets/appointment-cancel-key`, aber mit anderem Zweck; ein
  Absage-Token öffnet kein Abo. Gespeichert werden Seed und Hash in
  `appointment_staff_feed`, in eigener Zeile, damit eine neue Adresse die Version
  eines offenen Mitarbeiter-Formulars nicht ändert.
- „Neue Adresse erstellen“ ersetzt die Adresse sofort, „Abo beenden“ löscht sie;
  die alte Adresse antwortet dann mit `404`. Wird der Mitarbeiter gelöscht,
  verschwindet auch seine Adresse. Ein neuer Schlüssel macht alle Adressen ungültig.
- Inhalt: bestätigte Buchungen von 30 Tagen zurück bis ein Jahr voraus, höchstens
  2000, als `SUMMARY` „Terminart: Name“, dazu Ort und ein Link auf die Buchung im
  CMS. E-Mail, Telefon, Nachricht und Notiz stehen nicht im Abo. Abgesagte
  Buchungen fehlen und verschwinden beim nächsten Abruf aus dem Kalender. Die UIDs
  (`appointment-feed-…@host`) unterscheiden sich von denen der E-Mail-Anhänge.
- Antwort mit `text/calendar`, `Cache-Control: no-store` und ohne Sitzung; bei
  abgeschaltetem Modul `404`. Die Hinweise `REFRESH-INTERVAL` und `X-PUBLISHED-TTL`
  bitten um stündlichen Abruf, doch Google lädt abonnierte Kalender nur alle paar
  Stunden neu und lässt sich nicht beschleunigen. Neue Buchungen erfährt der
  Mitarbeiter sofort aus der E-Mail mit `.ics`.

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
mindestens einem aktiven Mitarbeiter: `id`, `name`, `description`, `duration`,
`location`).

Das Widget führt in drei Schritten durch Terminart, Tag und Uhrzeit (7 Tage je
Ansicht, Zeiten in der Zeitzone der Website) und Angaben. Laden, Fehler mit
Wiederholung, „nichts frei“ und Erfolg sind sichtbar. Ist ein Zeitfenster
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
| `GET /api/v1/appointments/services?locale=` | `{services, timezone}`: aktive Terminarten mit mindestens einem aktiven Mitarbeiter, Texte mit Rückfall auf die Standardsprache |
| `GET /api/v1/appointments/slots?service=&from=&to=` | `{days: [{date, slots: [{start, startsAt}]}]}`, Datum `YYYY-MM-DD`, höchstens 31 Tage je Abfrage |
| `POST /api/v1/appointments/bookings` | Buchen (nur JSON); `201`, `409 appointment_slot_taken`, `422` bei ungültigen Eingaben oder zu vielen offenen Terminen (`appointment_email_limit`), `429` beim Limit |
| `GET /api/v1/appointments/bookings/cancel/{token}` | `{booking, cancellable, deadline, contact}` für die Absageseite |
| `POST /api/v1/appointments/bookings/cancel/{token}` | Absagen; wiederholt ohne Wirkung, nach der Frist `409 appointment_cancel_closed` |
| `GET /api/v1/appointments/feeds/{token}.ics` | Kalender-Abo eines Mitarbeiters (siehe [Kalender-Abo](#kalender-abo)); unbekannte Tokens `404 appointment_feed_not_found` |

Der Buchungs-Body: `service`, `start` (lokale Zeit `YYYY-MM-DDTHH:MM`), `name`,
`email`, `phone`, `message`, `privacy: true`, `website` (verstecktes Feld, leer),
`locale` und optional `requestId` (32 Hex-Zeichen). Eine wiederholte `requestId`
liefert dieselbe Buchung, ohne eine zweite anzulegen oder erneut zu mailen.
Antwort: `{booking: {service, location, status, start, end, timezone}, mail}`.
Ohne freigeschaltetes Modul antworten alle Routen mit `404 appointments_disabled`.

Die öffentliche API nennt bei Zeitfenstern keine Mitarbeiter und gibt nie
E-Mail-Adressen von Mitarbeitern, andere Buchungen
oder interne Notizen heraus.

## Datenmodell

Tabellen mit dem üblichen Präfix ([TABLE-PREFIX.md](TABLE-PREFIX.md)):

- `appointment_type` (Stufe 2): Terminart mit Dauer, Puffern, Raster, Vorlauf,
  Fenster, Ort, aktiv, Reihenfolge, Version. Name und Beschreibung je Sprache als
  JSON-Spalte `texts` (`{"de-DE": {"name", "description"}}`); Pflicht ist nur der
  Name in der Standardsprache.
- `appointment_staff` (Stufe 2): Name, E-Mail, aktiv, optional `user_id`
  (`ON DELETE SET NULL`), Tageslimit, Version.
- `appointment_staff_type` (Stufe 2): Zuordnung von Mitarbeitern zu Terminarten.
- `appointment_opening_hours` (Stufe 2): Wochentag 1–7, Beginn und Ende in Minuten
  ab Mitternacht (lokale Uhrzeit), global.
- `appointment_exception` (Stufe 2): Datum, Art (`closed`/`open`), optional Beginn
  und Ende in Minuten, Notiz, global.
- `appointment_absence` (Stufe 2): Mitarbeiter, Beginn und Ende als lokale Uhrzeit
  ohne Zone, Notiz.
- `appointment_booking` (Stufe 3): `type_id` und `staff_id` (`ON DELETE SET NULL`),
  dazu Name der Terminart, Ort und Mitarbeitername als Kopie; `startsAt`/`endsAt`
  in UTC, `blockedFrom`/`blockedUntil` inklusive Puffer, Status, Name, E-Mail,
  Telefon, Nachricht, Sprache, Hash des Absage-Tokens (eindeutig), `requestId`
  (eindeutig, optional), interne Notiz, Zeitstempel, Version. Index auf
  (`staff_id`, `blockedFrom`, `blockedUntil`), `startsAt` und `email`.
  Stufe 4 ergänzt `cancelSeed`, `cancelReason`, `remindedAt` und `anonymizedAt`
  sowie den Index (`anonymizedAt`, `endsAt`).
- `appointment_staff_feed` (Stufe 5): eine Zeile je Mitarbeiter (`staff_id`
  eindeutig, `ON DELETE CASCADE`) mit Seed, Hash des Abo-Tokens (eindeutig) und
  `createdAt`.
- `appointment_settings` (Stufe 4): eine Zeile (`id = 1`) mit Absagefrist,
  Erinnerung, Speicherdauer, Limit je Adresse, `updatedAt` und Version; fehlt sie,
  gelten die Standardwerte.
- `cms_mail_outbox`: Anlass, Empfänger, Sprache, Inhalt, Status, Versuche,
  `send_after`, letzter Fehler.

Puffer werden bei der Buchung in `blocked_*` übernommen. So ändern spätere
Änderungen an einer Terminart bestehende Buchungen nicht.

## Datenschutz

- Nur Name, E-Mail und optional Telefon und Nachricht. Keine Gesundheitsdaten:
  Das Formular weist darauf hin, keine sensiblen Angaben zu machen.
- Der Website-Betreiber muss die Terminbuchung in seiner Datenschutzerklärung
  nennen. Da Vizyon selbst gehostet ist, gibt es keinen Drittanbieter für die
  Buchung, wohl aber für den SMTP-Versand.
- **Speicherdauer:** Standard 6 Monate nach dem Termin, in den Einstellungen änderbar.
  Danach anonymisiert `mail:send` die Kontaktdaten: Name, E-Mail, Telefon,
  Nachricht, interne Notiz, Absagegrund, `requestId` und `cancelSeed` werden
  geleert, `anonymizedAt` gesetzt. Zeit, Terminart, Mitarbeiter und Status
  bleiben für die Statistik erhalten. Zugleich löscht der Lauf versendete und
  fehlgeschlagene Termin-E-Mails (`appointment.*`) der Ausgangsliste, die vor
  diesem Zeitpunkt entstanden sind. Die Anonymisierung läuft auch bei
  abgeschaltetem Modul.
- Die Daten erscheinen nicht in Logs. Die Absage-Tokens werden nur als Hash gespeichert.
- Das Kalender-Abo enthält Terminart, Zeit, Ort und Namen der Besucher, aber keine
  Kontaktdaten. Wer die Adresse kennt, sieht diese Termine; Google, Microsoft oder
  Apple speichern sie im Kalender des Mitarbeiters. Der Betreiber nennt das in
  seiner Datenschutzerklärung, wenn er das Abo nutzt.

## Umsetzung in Stufen

1. **Grundlage (umgesetzt):** Feature `Mail` mit Outbox, SMTP und `mail:send`,
   Config-Freigabe, Recht `manageAppointments`, Migration der Outbox. Die
   Termin-Tabellen kommen mit den Entities in Stufe 2.
2. **Verwaltung (umgesetzt):** Öffnungszeiten, Ausnahmen, Terminarten, Mitarbeiter
   und Abwesenheiten im CMS, Migration `Version20261207090000`, CMS-API (siehe unten).
3. **Buchung (umgesetzt):** Berechnung der Zeitfenster, öffentliche API,
   Website-Baustein, Bestätigungs-E-Mails mit `.ics`, Absage-Link, Buchungsliste
   im CMS, Migration `Version20261208090000`.
4. **Ausbau (umgesetzt):** Tab Einstellungen, Erinnerungen, Wochen- und
   Monatsansicht, Absage mit Begründung, Anonymisierung, Kennzahlen in der
   Statistik, Migration `Version20261209090000`.
5. **Kalender und mehr:** Kalender-Abo je Mitarbeiter (umgesetzt, Migration
   `Version20261210090000`). Später: belegte Zeiten aus Google oder Outlook
   übernehmen, eigene Ansicht für Mitarbeiter, Bezahlung, Gruppentermine.

## CMS-API (Stufe 2)

Alle Routen liegen unter `/api/v1/admin/appointments`, brauchen eine Sitzung mit
`manageAppointments` und das freigeschaltete Modul (sonst `403` bzw. `404`).
Schreibende Routen sind `POST` mit CSRF-Token und antworten mit dem vollständigen
neuen Stand, wie `GET`.

| Route | Zweck |
| --- | --- |
| `GET ''` | Zeitzone, Sprachen, Öffnungszeiten mit `revision`, Ausnahmen, Terminarten (mit `staffIds`), Mitarbeiter (mit anstehenden Abwesenheiten), verknüpfbare Konten (nur Administratoren), `settings` (Regeln, `version`, `sender`, `mailConfigured`, `cancelLinks`) |
| `POST /settings` | Regeln `{version, cancelHours, reminderHours, retentionMonths, openPerEmail}` speichern; `version` ist vor dem ersten Speichern `0` |
| `POST /hours` | Ersetzt alle Wochenzeiten: `{revision, intervals: [{weekday, start, end}]}` |
| `POST /exceptions`, `POST /exceptions/{id}/delete` | Ausnahme `{date, kind, start, end, note}` anlegen oder löschen |
| `POST /types`, `POST /types/{id}`, `POST /types/{id}/delete` | Terminart anlegen, ändern (mit `version`) oder löschen |
| `POST /staff`, `POST /staff/{id}`, `POST /staff/{id}/delete` | Mitarbeiter anlegen, ändern (mit `version`) oder mit Abwesenheiten löschen |
| `POST /staff/{id}/absences`, `POST /absences/{id}/delete` | Abwesenheit `{start, end, note}` anlegen oder löschen |
| `POST /staff/{id}/feed`, `POST /staff/{id}/feed/delete` | Kalender-Adresse erstellen oder ersetzen bzw. löschen (ohne `version`); Mitarbeiter tragen `feedUrl` (oder `null`), ohne `WEBSITE_ORIGIN` `422 appointment_origin_missing` |

- Eine veraltete `version` oder `revision` ergibt `409 appointment_conflict`;
  ungültige Felder ergeben `422` mit `error.fields`.
- Nur Administratoren verknüpfen Benutzerkonten; Redakteure behalten eine bestehende
  Verknüpfung unverändert.
- Grenzen: 100 Terminarten, 200 Mitarbeiter, 1000 Ausnahmen, 500 Abwesenheiten je
  Mitarbeiter, 10 Zeiträume je Wochentag. Eine Abwesenheit dauert höchstens ein Jahr.
- Schreibvorgänge laufen in einer Transaktion mit Sperre auf der Installationszeile,
  damit gleichzeitige Änderungen nicht verloren gehen.

## CMS-API für Buchungen (Stufe 3)

Ebenfalls unter `/api/v1/admin/appointments`, mit Sitzung und `manageAppointments`:

| Route | Zweck |
| --- | --- |
| `GET /bookings?from=&to=&staff=&type=&status=` | Buchungen nach Beginn, dazu Filterlisten und `mail: {configured, cancelLinks}` |
| `GET /bookings/{id}` | `{booking, candidates, cancelHours}`; `candidates` sind freie Mitarbeiter für eine Zuweisung |
| `GET /bookings/metrics?from=&to=` | Kennzahlen nach Termintag (höchstens 366 Tage): `summary` und `types` mit `total`, `held`, `upcoming`, `noShow`, `cancelledByCustomer`, `cancelledByStaff`, `noShowRate`, `cancellationRate` |
| `POST /bookings/{id}/cancel` | Absagen (`cancelled_by_staff`), optional `{version, reason}` (bis 500 Zeichen, geht an den Besucher) |
| `POST /bookings/{id}/no-show`, `/confirm` | Nicht erschienen (ab Beginn), wieder bestätigen |
| `POST /bookings/{id}/note` | Interne Notiz `{version, note}` (bis 2.000 Zeichen) |
| `POST /bookings/{id}/assign` | `{version, staffId}` an einen freien Mitarbeiter |

Alle Aktionen verlangen `version`; eine veraltete ergibt `409 appointment_conflict`,
eine Aktion, die nicht zum Status passt, `409 appointment_action_unavailable`.

## Tests

- **Umgesetzt (Stufe 2):** `tests/appointments.php` (HTTP, Rechte, Validierung,
  Konflikte), `tests/appointments-migration.php` (Migration passt zum Mapping,
  wiederaufnehmbar) und `tests/appointments-ui.mjs` (Zustände, Schreibwege, Ganztägig).
- **Umgesetzt (Stufe 3):** `tests/appointment-slots.php` (Raster, Puffer, Sommer-
  und Winterzeit, Ausnahmen, Abwesenheiten, Tageslimit, Zuteilung, Vorlauf und
  Fenster), `tests/appointment-bookings.php` (öffentliche API, Bot-Feld, Limits,
  E-Mails mit `.ics`, Absage, CMS-Aktionen), `tests/appointment-booking-race.php`
  (vier parallele Buchungen desselben Platzes auf MariaDB: genau eine Buchung,
  dreimal `409`; braucht `TEST_DATABASE_URL`), `tests/appointment-booking-ui.mjs`
  (Website-Widget und Absageseite) und der Buchungs-Tab in `tests/appointments-ui.mjs`.
- **Umgesetzt (Stufe 4):** `tests/appointment-reminders.php` (Einstellungen mit
  Konflikt und Validierung, Absagefrist und Limit aus den Einstellungen,
  Erinnerungen einmalig mit demselben Link, ohne Link bei fehlendem Seed, keine
  Erinnerung bei später Buchung, Absage mit Begründung, Kennzahlen,
  Anonymisierung samt Ausgangsliste), Aufgaben in `tests/mail-outbox.php`, Woche,
  Monat und Einstellungen in `tests/appointments-ui.mjs`, Kennzahlen in
  `tests/statistics-ui.mjs`.
- **Umgesetzt (Stufe 5):** `tests/appointment-feeds.php` (Adresse ohne
  Versionswechsel, Inhalt und Escaping, keine Kontaktdaten, Absagen verschwinden,
  Absage-Token öffnet kein Abo, neue Adresse ersetzt die alte, Löschen auch mit dem
  Mitarbeiter, Modul aus, Zeitraum), Migration in `tests/appointments-migration.php`,
  Bedienung in `tests/appointments-ui.mjs`.

- **Berechnung der Zeitfenster:** Raster, Puffer, Vorlauf, Fenster, Ausnahmen,
  Plätze, Abwesenheiten, Tageslimit, Zuteilung an Mitarbeiter, Sommer- und Winterzeit.
- **Gleichzeitige Buchungen:** Zwei parallele Buchungen desselben Zeitfensters
  ergeben genau eine Buchung und einmal `409`.
- **HTTP:**
  - Validierung (`422`) und Rate Limit (`429`).
  - Kein Zugriff ohne `manageAppointments`.
  - Die öffentliche API gibt keine internen Daten heraus.
- **Outbox:** Ein SMTP-Fehler lässt die Buchung bestehen, es folgen Wiederholungen
  bis zum Endstatus, parallele Läufe von `mail:send` sind gesperrt.
- **Migration und Anonymisierung** nach Ablauf der Frist.
