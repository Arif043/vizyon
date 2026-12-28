# Funnels für Downloads

Ein Download ist die erste Stufe eines Funnels: Der Besucher sieht das Formular,
trägt sich ein, bestätigt seine Adresse, geht einen nächsten Schritt und bucht am
Ende einen Termin. Vizyon führt durch diese Stufen und misst sie. Grundlage ist
[DOWNLOADS.md](DOWNLOADS.md); Feature-Ordner `src/Feature/Download/`, Migration
`Version20261228090000`.

| Baustein | Wo | Wozu |
| --- | --- | --- |
| Nächster Schritt | Formular der Datei, „Nach dem Download“ | Angebot auf der Seite hinter dem E-Mail-Link, direkt nach dem Download |
| Follow-up-E-Mails | Formular der Datei | Reihe von bis zu 10 E-Mails nach der Bestätigung |
| Split-Test | Formular der Datei, „Eigene Seite“ | Zweite Überschrift gegen die erste testen |
| Herkunft | automatisch | Quelle, Kampagne und Einstiegsseite je Kontakt |
| Ziel Termin | automatisch | Kontakte, die danach einen Termin buchen |
| Auswertung | Tab „Funnel“ | Stufen, Quoten, Engpass, Split-Test, Herkunft |

## Entscheidungen

- **Stufe für Stufe:** Jede Datei gegen E-Mail-Adresse ist ein Funnel. Freie
  Dateien haben keinen: ohne Formular gibt es nichts zu messen. Sie können aber
  einen nächsten Schritt zeigen.
- **Kein Besucherprofil:** Kein Cookie, kein Speicher im Browser, keine Kennung.
  Aufrufe des Formulars sind Tagessummen je Datei. Alles Weitere hängt am
  Kontakt, der seine Adresse selbst angegeben hat.
- **Ein Engpass:** Die Auswertung nennt die erste Stufe unter ihrem Richtwert,
  nicht alle Schwächen zugleich. Richtwerte: Eintragung ab 20 %, Bestätigung ab
  60 %, nächster Schritt ab 10 % (`FunnelMath::BENCHMARKS`). Unter 30 Personen in
  einer Stufe gibt es keine Aussage.
- **Follow-up nur mit Einwilligung:** Die Reihe geht nur an Kontakte, die das
  Newsletter-Häkchen gesetzt und ihre Adresse bestätigt haben. Der Text der
  Einwilligung sollte weitere E-Mails zum Thema der Datei nennen.
- **Reach oder Vizyon, nicht beides:** Sendet Hostinger Reach für eine Datei
  schon eine Automation, bleibt die Reihe in Vizyon aus. Sonst bekommt der
  Kontakt zwei Reihen. Eine Abmeldung in Vizyon stoppt die Reihe und die
  Übertragung nach Reach; ein Kontakt, der schon in Reach steht, wird dort nicht
  entfernt.

## Nächster Schritt

Überschrift, Text, Beschriftung des Buttons und Ziel: ein Pfad der Website wie
`/termin` (mit `APP_BASE_PATH` davor) oder eine Adresse mit `https://`. Der Block erscheint auf
`/downloads/confirm`, sobald der Download begonnen hat. Der erste Klick je
Kontakt zählt als Stufe „Nächsten Schritt geklickt“. Bei freien Dateien
erscheint der Block im Baustein unter dem Link, sobald er benutzt wurde; gezählt
wird dort nichts.

## Follow-up-E-Mails

Je E-Mail: Tag (0 bis 90, aufsteigend), Betreff und Text. Tag 0 ist der Start
der Reihe; danach zählt der Abstand zur E-Mail davor, mindestens ein Tag. Fällt
der Cron aus oder startet ein alter Kontakt die Reihe, kommen die E-Mails
deshalb nacheinander und nie mehrere auf einmal.
`{title}` wird zum Titel der Datei, Adressen mit `https://` werden zu Links,
sonst bleibt alles Text. „Gerüst mit fünf E-Mails einfügen“ legt eine Reihe an
den Tagen 0, 1, 3, 5 und 7 an: Bühne bereiten, Problem, Einsicht, unerwarteter
Nutzen, Einladung. Die Texte in eckigen Klammern sind zu ersetzen.

- Die Reihe startet mit dem Download über den E-Mail-Link, je Kontakt einmal.
- Wer sich abgemeldet hat und später das Häkchen erneut setzt, ist nach der
  Bestätigung des neuen Links wieder Newsletter-Kontakt (Reach, Export). Die
  Reihe beginnt nicht noch einmal.
- `vendor/bin/vizyon mail:send` verschickt fällige E-Mails (höchstens 50 je Lauf).
- Unter jeder E-Mail stehen die Fußzeile aus „Allgemein → E-Mail-Texte“
  („Follow-up-Reihe: Fußzeile“, [MAIL-TEXTS.md](MAIL-TEXTS.md)) und der
  Abmeldelink `/downloads/unsubscribe#<token>`. Anschrift und Impressum gehören
  in die Fußzeile.
- Die Reihe endet, wenn alle E-Mails gesendet sind, der Kontakt sich abmeldet,
  die Datei zurückgezogen oder gelöscht wird oder, mit „Beenden, sobald der
  Kontakt einen Termin bucht“, nach einer Buchung.
- Geänderte Texte gelten für alle E-Mails, die noch nicht gesendet sind.
- Die Abmeldeseite zeigt Datei und gekürzte Adresse; erst ein Klick meldet ab.
  E-Mail-Scanner, die Links vorab öffnen, melden damit niemanden ab.

Das Abmelde-Token entsteht aus einem Zufallswert am Kontakt und dem privaten
Schlüssel `var/secrets/appointment-cancel-key`, den auch die Absagelinks der
Termine nutzen. Gespeichert wird nur sein Hash. Geht der Schlüssel verloren,
enden die alten Abmeldelinks.

## Split-Test

„Zweite Überschrift für den Split-Test“ und „Zweite Einleitung“ unter „Eigene
Seite“. Solange eines der Felder gefüllt ist, zeigt die Seite der Datei bei
jedem Aufruf zufällig Variante A oder B. `$downloadPage['variant']` nennt sie
(`a`, `b` oder `null` ohne Test); das Core-Partial gibt sie als `data-variant`
an den Baustein weiter, damit Aufruf und Eintragung für dieselbe Variante
zählen. Vorlagen brauchen dafür nichts zu ändern.

- Gezählt wird nur auf der eigenen Seite. Der Baustein auf anderen Seiten
  zählt in keiner Variante.
- Ändert sich ein Text von B, beginnt der Test am selben Tag neu
  (`page.testSince`). Er zählt seit diesem Tag, unabhängig vom gewählten Zeitraum.
- Ein Ergebnis gibt es ab 100 Besuchern je Variante. „Liegt klar vorn“ heißt:
  Der Unterschied ist bei 95 % Sicherheit kein Zufall.
- Seiten mit Split-Test dürfen nicht als Ganzes im Cache liegen.

## Herkunft

Der Baustein liest beim Absenden die Adresse der aktuellen Seite: `utm_source`
und `utm_campaign`, sonst den Host der verweisenden Website, dazu den Pfad der
Seite. So ist zu sehen, welcher Blogbeitrag oder welche Kampagne Kontakte
bringt. Die erste bekannte Herkunft eines Kontakts bleibt. Unbrauchbare Werte
werden leer gespeichert und halten keine Anfrage auf.

## Ziel Termin

`mail:send` markiert Kontakte, deren E-Mail-Adresse nach der Anfrage einen
Termin gebucht hat ([APPOINTMENTS.md](APPOINTMENTS.md)). Abgesagte Termine zählen
nicht; gezählt wird am Tag der Buchung. Der Abgleich läuft nur über die Adresse,
die der Besucher zweimal selbst angegeben hat, ohne Rücksicht auf Groß- und
Kleinschreibung.

## Auswertung

Tab **Funnel** (`#downloads/funnel`), Zeitraum 7, 30, 90 oder 365 Tage. Je Datei:

- die Stufen mit Zahl und Quote zur Stufe davor,
- ein Satz zum Stand: der Engpass mit einem Vorschlag, zu wenige Besucher, oder
  alles über den Richtwerten,
- gesendete Follow-up-E-Mails und Abmeldungen,
- der Split-Test mit beiden Varianten und einem Urteil,
- Herkunft und Einstiegsseiten (je die 8 häufigsten) mit Kontakten, Bestätigten
  und Terminen.

Die Liste der Kontakte zeigt Herkunft, „Weitergeklickt“, „Termin gebucht“, die
Zahl der Follow-up-E-Mails und „Abgemeldet“; der CSV-Export hat dafür eigene
Spalten.

## API

| Methode und Pfad | Zweck |
| --- | --- |
| `POST /api/v1/downloads/{id}/views` | Aufruf des Formulars zählen, `variant` optional (`a`, `b`); `204`; 120 je Netzadresse und Stunde |
| `POST /api/v1/downloads/{id}/requests` | zusätzlich `origin` optional: `source`, `campaign`, `entryPath`, `variant` |
| `GET /api/v1/downloads/links/{token}` | zusätzlich `nextStep` (`heading`, `text`, `label`, `url`) oder `null` |
| `POST /api/v1/downloads/links/{token}/next` | Klick auf den nächsten Schritt zählen; `counted` |
| `GET /api/v1/downloads/unsubscribe/{token}` | `title`, gekürzte `email`, `unsubscribed` |
| `POST /api/v1/downloads/unsubscribe/{token}` | abmelden |
| `GET /api/v1/admin/downloads/funnel?days=30` | Auswertung (Session oder API-Token) |
| `POST /api/v1/admin/downloads[/{id}]` | zusätzlich `nextStep` (`enabled`, `heading`, `text`, `label`, `url`), `series` (`enabled`, `stopOnBooking`, `mails[]` mit `day`, `subject`, `body`) und in `page` `headingB`, `introB`; fehlen `nextStep` oder `series`, bleiben die gespeicherten |

Fehler der Felder kommen als `nextStep.<feld>`, `series.enabled`, `series.mails`
und `series.mails.<nr>.<feld>`.

## Daten

- `cms_download_offers`: `nextStep`, `series` (JSON).
- `cms_download_leads`: `source`, `campaign`, `entryPath`, `variant`,
  `nextStepAt`, `bookedAt`, `seriesStep`, `seriesNextAt`, `unsubscribedAt`, `consentRenewed`,
  `unsubscribeSeed`, `unsubscribeHash`.
- `cms_download_funnel_days`: je Datei, Tag und Variante die Summen `views`,
  `requests`, `confirmations`, `nextSteps`, `bookings`, `mails`, `unsubscribes`.
  Die Zeilen enthalten keine Angaben zu Personen und bleiben nach dem Löschen
  eines Kontakts bestehen.

Die Migration ist additiv und wiederholbar: `vendor/bin/vizyon migrations
migrate`, danach in der Website `composer assets`.

## Datenschutz

Die Datenschutzerklärung der Website sollte nennen: die gespeicherte Herkunft
(Quelle, Kampagne, Einstiegsseite), die Follow-up-E-Mails mit Abmeldung und den
Abgleich mit Terminbuchungen über die E-Mail-Adresse. Das ist keine
Rechtsberatung.

## Tests

- `composer test:downloads` enthält `tests/download-funnel.php`: nächster
  Schritt, Herkunft, Aufrufzähler, Split-Test, Reihe mit Abmeldung und Ende
  nach Buchung, Ziel Termin, Auswertung und ihre Rechnung.
- `composer test:download-migration`: Spalten, Tabelle, Wiederholung, Rückbau.
- `npm test`: `tests/download-funnel-ui.mjs` (Baustein, Link- und Abmeldeseite)
  und `tests/download-funnel-admin.mjs` (Formular, Tab „Funnel“, Kontakte).
