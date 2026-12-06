# Termine (Konzept)

Status: Stufe 1 (E-Mail-Versand, Config-Freigabe, Recht) und Stufe 2
(Verwaltung im CMS) sind umgesetzt; Buchung und alles Weitere sind Konzept.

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

1. Die Zeilen aller Mitarbeiter dieser Terminart werden in fester Reihenfolge
   (nach ID) gesperrt (`SELECT … FOR UPDATE`), damit keine Verklemmung entsteht.
2. Innerhalb dieser Sperre wird ein freier Mitarbeiter neu bestimmt.
3. Erst dann wird gespeichert.

Ist kein Mitarbeiter mehr frei, antwortet die API mit `409`. Die Website
lädt dann die freien Zeitfenster neu und behält die Eingaben.

**Missbrauchsschutz.** Der vorhandene `RateLimiter` begrenzt Buchungen je
Client-Adresse, z. B. 5 pro Stunde. Ein verstecktes Feld fängt einfache Bots ab.
Pro E-Mail-Adresse sind höchstens 3 zukünftige Buchungen erlaubt (einstellbar).

**Absage durch Besucher.** Jede Buchung erhält einen zufälligen Absage-Token.
Gespeichert wird nur sein Hash. Der Link in der E-Mail öffnet eine Seite mit
ausdrücklicher Bestätigung; ein reines `GET` sagt nicht ab. Bis zu einer
einstellbaren Frist vor Beginn ist eine Absage möglich, danach zeigt die Seite
die Kontaktdaten des Betreibers. Umbuchen durch Besucher ist zunächst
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
│   └── Mitarbeiter  – Kontakt, Terminarten, Abwesenheiten, Tageslimit
└── Einstellungen [Tab] – Absender, Erinnerung, Absagefrist, Speicherdauer
```

- Status einer Buchung: `confirmed`, `cancelled_by_customer`, `cancelled_by_staff`
  und `no_show`. Abgesagte Buchungen geben ihr Zeitfenster sofort frei.
- Buchungen lassen sich im CMS einem anderen freien Mitarbeiter zuweisen.
- Sagt der Betreiber ab, erhält der Besucher eine E-Mail, auf Wunsch mit Begründung.
- Wochen- und Monatsansicht folgen in Phase 2. Am Handy bleibt die Tagesliste
  die Hauptansicht.
- Umgesetzt (Stufe 2) sind die Tabs Öffnungszeiten, Terminarten und Mitarbeiter
  unter `#appointments`, `#appointments/types[/id|/new]` und
  `#appointments/staff[/id|/new]`. Buchungen und Einstellungen folgen mit Stufe 3.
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
  100 fällige Einträge je Lauf und legt ab Stufe 4 Erinnerungen an. Eine
  Dateisperre in `var/mail/` beendet parallele Läufe ohne Fehler.
  `mail:send --status` zeigt SMTP-Status und Anzahl je Zustand.

**E-Mails.** Alle in der Sprache der Buchung, als Text und als einfaches HTML:

| Anlass | An | Inhalt |
| --- | --- | --- |
| Buchung | Besucher | Bestätigung, Ort, Absagelink, `.ics`-Anhang |
| Buchung | Mitarbeiter | Neue Buchung mit Kontaktdaten, `.ics` |
| Absage durch Besucher | Mitarbeiter | Hinweis, Zeitfenster wieder frei |
| Absage durch Betreiber | Besucher | Hinweis, optionale Begründung |
| Erinnerung (z. B. 24 h vorher) | Besucher | Erinnerung mit Absagelink |

Die `.ics`-Datei folgt RFC 5545 mit stabiler `UID` je Buchung. Bei einer Absage
geht `METHOD:CANCEL` hinaus, damit Kalenderprogramme den Termin entfernen.

## Website-Anbindung

Nach dem Muster der Kommentare ([COMMENTS.md](COMMENTS.md)): ein Core-Partial
`templates/website/appointments.php` mit `css/appointments.css` und
`js/appointments/public.js`, das `[data-public-appointments]` selbst startet.
PHP-Websites lesen Terminarten über einen Vertrag in `src/Api/` (z. B.
`PublishedAppointments`).

Öffentliche API, ohne Sitzung, ohne Cookie, immer `no-store`:

| Methode und Pfad | Zweck |
| --- | --- |
| `GET /api/v1/appointments/services?locale=` | Aktive Terminarten mit mindestens einem aktiven Mitarbeiter |
| `GET /api/v1/appointments/slots?service=&from=&to=` | Freie Zeitfenster, höchstens 31 Tage je Abfrage |
| `POST /api/v1/appointments/bookings` | Buchen; `201`, `409` bei vergebenem Zeitfenster, `422` bei ungültigen Eingaben, `429` beim Limit |
| `GET /api/v1/appointments/bookings/cancel/{token}` | Zusammenfassung für die Absageseite |
| `POST /api/v1/appointments/bookings/cancel/{token}` | Absagen |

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
- `appointment_booking`: Terminart, Mitarbeiter, `starts_at`/`ends_at` in UTC,
  `blocked_from`/`blocked_until` inklusive Puffer, Status, Name, E-Mail, Telefon,
  Nachricht, Sprache, Hash des Absage-Tokens, interne Notiz, Zeitstempel, Version.
  Index auf (`staff_id`, `blocked_from`, `blocked_until`).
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
  Danach anonymisiert `mail:send` die Kontaktdaten; Zeit, Terminart und Status
  bleiben für die Statistik erhalten.
- Die Daten erscheinen nicht in Logs. Die Absage-Tokens werden nur als Hash gespeichert.

## Umsetzung in Stufen

1. **Grundlage (umgesetzt):** Feature `Mail` mit Outbox, SMTP und `mail:send`,
   Config-Freigabe, Recht `manageAppointments`, Migration der Outbox. Die
   Termin-Tabellen kommen mit den Entities in Stufe 2.
2. **Verwaltung (umgesetzt):** Öffnungszeiten, Ausnahmen, Terminarten, Mitarbeiter
   und Abwesenheiten im CMS, Migration `Version20261207090000`, CMS-API (siehe unten).
3. **Buchung:** Berechnung der Zeitfenster, öffentliche API, Website-Baustein,
   Bestätigungs-E-Mails mit `.ics`, Absage-Link, Buchungsliste im CMS.
4. **Ausbau:** Erinnerungen, Wochen- und Monatsansicht, Absage mit Begründung,
   Anonymisierung, Kennzahlen in der Statistik.
5. **Später:** Abgleich mit Google- oder Outlook-Kalendern, eigene Ansicht für
   Mitarbeiter, Bezahlung, Gruppentermine.

## CMS-API (Stufe 2)

Alle Routen liegen unter `/api/v1/admin/appointments`, brauchen eine Sitzung mit
`manageAppointments` und das freigeschaltete Modul (sonst `403` bzw. `404`).
Schreibende Routen sind `POST` mit CSRF-Token und antworten mit dem vollständigen
neuen Stand, wie `GET`.

| Route | Zweck |
| --- | --- |
| `GET ''` | Zeitzone, Sprachen, Öffnungszeiten mit `revision`, Ausnahmen, Terminarten (mit `staffIds`), Mitarbeiter (mit anstehenden Abwesenheiten), verknüpfbare Konten (nur Administratoren) |
| `POST /hours` | Ersetzt alle Wochenzeiten: `{revision, intervals: [{weekday, start, end}]}` |
| `POST /exceptions`, `POST /exceptions/{id}/delete` | Ausnahme `{date, kind, start, end, note}` anlegen oder löschen |
| `POST /types`, `POST /types/{id}`, `POST /types/{id}/delete` | Terminart anlegen, ändern (mit `version`) oder löschen |
| `POST /staff`, `POST /staff/{id}`, `POST /staff/{id}/delete` | Mitarbeiter anlegen, ändern (mit `version`) oder mit Abwesenheiten löschen |
| `POST /staff/{id}/absences`, `POST /absences/{id}/delete` | Abwesenheit `{start, end, note}` anlegen oder löschen |

- Eine veraltete `version` oder `revision` ergibt `409 appointment_conflict`;
  ungültige Felder ergeben `422` mit `error.fields`.
- Nur Administratoren verknüpfen Benutzerkonten; Redakteure behalten eine bestehende
  Verknüpfung unverändert.
- Grenzen: 100 Terminarten, 200 Mitarbeiter, 1000 Ausnahmen, 500 Abwesenheiten je
  Mitarbeiter, 10 Zeiträume je Wochentag. Eine Abwesenheit dauert höchstens ein Jahr.
- Schreibvorgänge laufen in einer Transaktion mit Sperre auf der Installationszeile,
  damit gleichzeitige Änderungen nicht verloren gehen.

## Tests

- **Umgesetzt (Stufe 2):** `tests/appointments.php` (HTTP, Rechte, Validierung,
  Konflikte), `tests/appointments-migration.php` (Migration passt zum Mapping,
  wiederaufnehmbar) und `tests/appointments-ui.mjs` (Zustände, Schreibwege, Ganztägig).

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
