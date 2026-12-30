# Funnels

Ein Funnel führt Besucher Schritt für Schritt von einer Quelle zum Erstgespräch:
Quelle, Eintragungsseite mit Lead-Magnet, Bestätigungs-E-Mail, Dankeseite mit
Angebot, Ziel und Follow-up-E-Mails. Vizyon zeigt ihn als Diagramm, führt durch
die Schritte und zählt sie je Quelle. Jede Datei, die es gegen eine
E-Mail-Adresse gibt, ist genau ein Funnel. Grundlage ist
[DOWNLOADS.md](DOWNLOADS.md); die Engine liegt in `src/Feature/Download/`, das
Diagramm in `src/Feature/Funnel/`, Migrationen `Version20261228090000` und
`Version20261230090000`.

| Schritt im Diagramm | Kennung | Gehört zu | Einstellungen |
| --- | --- | --- | --- |
| Quelle | `other`, `s` + 8 Hex | Funnel | Art (`page`, `link`), Ziel, Titel |
| Lead-Magnet | `magnet` | Datei | nur lesbar |
| Eintragungsseite | `optin` | eigene Seite der Datei | `heading`, `intro`, `headingB`, `introB`; `path` nur lesbar |
| Bestätigungs-E-Mail | `confirm` | E-Mail-Texte | keine |
| Dankeseite mit Angebot | `thanks` | nächster Schritt | `heading`, `text`, `label` |
| Ziel | `goal` | nächster Schritt | `url` |
| Follow-up-E-Mail | `m0`, `m1`, … | Reihe | `day`, `subject`, `body` |

## Diagramm

Erlaubt sind nur diese Verbindungen: Quelle → Eintragungsseite, Lead-Magnet →
Eintragungsseite, Eintragungsseite → Bestätigungs-E-Mail, Bestätigungs-E-Mail →
Dankeseite, Dankeseite → Ziel, Dankeseite → E-Mail, E-Mail → E-Mail. Jeder
Schritt hat höchstens einen Nachfolger je Art, E-Mails und Ziel höchstens einen
Vorgänger, und jede Quelle führt zur Eintragungsseite (`FunnelRules`).

- **Die Datei bleibt die Wahrheit.** Das Diagramm schreibt in die Datei: die
  Texte der Eintragungsseite, den nächsten Schritt und die Reihe. Die Tabelle
  `cms_funnels` hält nur Positionen, Quellen und unverbundene Schritte.
- **Verbunden heißt aktiv.** Führt die Dankeseite zum Ziel, ist der nächste
  Schritt eingeschaltet. Die E-Mails, die an der Dankeseite hängen, sind die
  Reihe, in der Reihenfolge der Kette. Unverbundene E-Mails und ein
  unverbundenes Ziel bleiben als Entwurf im Diagramm und werden nicht benutzt.
- **Nummern folgen der Kette.** Nach dem Speichern heißen die gesendeten
  E-Mails `m0`, `m1`, … in ihrer Reihenfolge, Entwürfe folgen danach.
- **Ganz oder gar nicht.** Ein Diagramm mit einem Fehler ändert nichts. Fehler
  kommen je Schritt als `<kennung>.<feld>`, etwa `m1.day`, `goal.url`,
  `s1a2b3c4d.target`; Fehler des Aufbaus unter `graph`.
- **Den Pfad der Eintragungsseite** und die Einwilligungstexte ändert man an der
  Datei, nicht im Diagramm.

## Quellen und Zahlen

Eine Quelle ist ein Kampagnenlink (`link`, Ziel ist der Wert von `utm_source`)
oder eine Seite der Website (`page`, Ziel ist ihr Pfad, etwa ein Blogbeitrag
mit dem Formular). Ein Kampagnenlink gewinnt vor der Seite; alles andere zählt
unter „Direkt und andere Wege“ (`other`). Die Zuordnung geschieht beim Aufruf
des Formulars und bei der Anfrage; ein Kontakt behält seine erste Quelle
(`originKey`).

`stats` nennt je Quelle, wie viele Menschen jeden Schritt erreicht haben:
die Quelle selbst und `optin` (Aufrufe des Formulars), `confirm` (eingetragen),
`thanks` (bestätigt), `goal` (weitergeklickt), `m0` … (Kontakte, die diese
E-Mail bekommen haben). `booked` nennt die gebuchten Termine je Quelle. Zahlen
einer gelöschten Quelle zählen als `other`; Zahlen von vor dieser Version
ebenfalls. Quote, Absprung und Engpass rechnet das Dashboard aus diesen Zahlen.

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

Im Diagramm sind das die Schritte „Dankeseite mit Angebot“ und „Ziel“. Überschrift, Text, Beschriftung des Buttons und Ziel: ein Pfad der Website wie
`/termin` (mit `APP_BASE_PATH` davor) oder eine Adresse mit `https://`. Der Block erscheint auf
`/downloads/confirm`, sobald der Download begonnen hat. Der erste Klick je
Kontakt zählt als Stufe „Nächsten Schritt geklickt“. Bei freien Dateien
erscheint der Block im Baustein unter dem Link, sobald er benutzt wurde; gezählt
wird dort nichts.

## Follow-up-E-Mails

Im Diagramm ist jede E-Mail ein eigener Schritt, verbunden ab der Dankeseite. Je E-Mail: Tag (0 bis 90, aufsteigend), Betreff und Text. Tag 0 ist der Start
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

„Überschrift B“ und „Einleitung B“ im Schritt „Eintragungsseite“ des Diagramms.
Solange eines der Felder gefüllt ist, zeigt die Seite der Datei bei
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

## Kontakte

Die Liste der Kontakte zeigt Herkunft, „Weitergeklickt“, „Termin gebucht“, die
Zahl der Follow-up-E-Mails und „Abgemeldet“; der CSV-Export hat dafür eigene
Spalten.

## API

| Methode und Pfad | Zweck |
| --- | --- |
| `POST /api/v1/downloads/{id}/views` | Aufruf des Formulars zählen; optional dieselbe Herkunft wie bei der Anfrage (`source`, `campaign`, `entryPath`, `variant`); `204`; 120 je Netzadresse und Stunde |
| `POST /api/v1/downloads/{id}/requests` | zusätzlich `origin` optional: `source`, `campaign`, `entryPath`, `variant` |
| `GET /api/v1/downloads/links/{token}` | zusätzlich `nextStep` (`heading`, `text`, `label`, `url`) oder `null` |
| `POST /api/v1/downloads/links/{token}/next` | Klick auf den nächsten Schritt zählen; `counted` |
| `GET /api/v1/downloads/unsubscribe/{token}` | `title`, gekürzte `email`, `unsubscribed` |
| `POST /api/v1/downloads/unsubscribe/{token}` | abmelden |
| `GET /api/v1/admin/funnels?days=30` | alle Funnels: `days`, `periods`, `funnels[]` mit `id`, `name`, `version`, `published`, `locale`, `nodes[]` (`id`, `type`, `title`, `x`, `y`, `settings`, `fixed`), `edges[]` (`from`, `to`), `stats`, `booked`, `test`; `days` ist 7, 30, 90 oder 365 |
| `POST /api/v1/admin/funnels/{id}?days=30` | Diagramm speichern: `version`, `nodes[]`, `edges[]`; Antwort `days` und `funnel`; `409 funnel_conflict` bei veralteter Version, `422 invalid_funnel` mit `fields` |
| `POST /api/v1/admin/downloads[/{id}]` | zusätzlich `nextStep` (`enabled`, `heading`, `text`, `label`, `url`), `series` (`enabled`, `stopOnBooking`, `mails[]` mit `day`, `subject`, `body`) und in `page` `headingB`, `introB`; fehlen `nextStep` oder `series`, bleiben die gespeicherten |

Fehler der Felder kommen als `nextStep.<feld>`, `series.enabled`, `series.mails`
und `series.mails.<nr>.<feld>`.

## Daten

- `cms_download_offers`: `nextStep`, `series` (JSON).
- `cms_funnels`: je Datei `layout`, `sources`, `loose` (JSON).
- `cms_download_leads`: `source`, `campaign`, `entryPath`, `variant`, `originKey`,
  `nextStepAt`, `bookedAt`, `seriesStep`, `seriesNextAt`, `unsubscribedAt`, `consentRenewed`,
  `unsubscribeSeed`, `unsubscribeHash`.
- `cms_download_funnel_days`: je Datei, Tag, Variante und Quelle (`origin`) die Summen `views`,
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
  nach Buchung, Ziel Termin, Zahlen je Schritt und ihre Rechnung; `tests/funnel-graph.php`
  (auch `composer test:funnels`): Diagramm aus der Datei, Regeln, Speichern,
  unverbundene Schritte, Zahlen je Quelle, Löschen.
- `composer test:download-migration`: Spalten, Tabelle, Wiederholung, Rückbau.
- `npm test`: `tests/download-funnel-ui.mjs` (Baustein, Link- und Abmeldeseite)
  und `tests/download-funnel-admin.mjs` (Regeln, Zahlen und Bearbeiten des Diagramms, Formular, Kontakte).
