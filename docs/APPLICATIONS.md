# Bewerbungs-Funnel

Für Angebote über etwa 2.000 Euro: Fallstudie, Bewerbung, Vorbereitung, Gespräch. Er ist die dritte Art Funnel
neben [Lead-Magnet und Newsletter-Anmeldung](FUNNELS.md); die Logik liegt in `src/Feature/Application/`,
Migration `Version20270103090000`.

## Kette

Quellen → Aufhänger → Fallstudie (E-Mail-Eintrag) → Nach dem Eintragen → Dankeseite → **Bewerbung** →
**Vorbereitung** → **Gespräch** → Follow-up → Danach.

- **Anlegen:** „Neuer Funnel“ → „Bewerbung“ (`#funnels/new/application`, API: `application: true` beim Anlegen).
  Der Funnel hat keine Datei; die Art lässt sich nicht ändern.
- **Fallstudie:** eigene Seite des Angebots oder eine Seite aus „Inhalt“ im Schritt `optin`.
- **Nach dem Eintragen und Dankeseite** führen ohne eigene Angaben direkt zur Bewerbung.
- **Bewerbung:** Seite aus „Inhalt“ oder die eingebaute Seite `/apply/<id>`. 1 bis 12 Fragen der Arten Text,
  Auswahl und Zahl. Eine Regel „geeignet, wenn …“ gibt es bei Auswahl (erlaubte Antworten) und Zahl (ab, bis);
  geeignet ist, wer alle Regeln erfüllt. Besucher sehen die Regeln nie.
- **Nicht geeignet:** freundliche Absage (Standard) oder trotzdem buchen lassen.
- **Vorbereitung:** Text „was vor dem Gespräch zu tun ist“ mit der Terminbuchung darunter, auf Wunsch eine Seite
  aus „Inhalt“ (dorthin wird weitergeleitet). Die Terminart ist wählbar.
- **Gespräch:** Liste der Bewerbungen mit Antworten, Eignung, Status (neu, Gespräch geplant, gewonnen, verloren),
  Auftragswert, CSV-Export und Löschen.
- **Follow-up:** wie bei anderen Funnels nur mit Newsletter-Einwilligung und bestätigter Adresse; es endet mit der
  Bewerbung und startet danach nicht mehr.

## Einwilligungen

Die E-Mail-Adresse auf der Fallstudienseite wird wie gewohnt per Link bestätigt. Die Bewerbung ist eine Anfrage:
Die Person will, dass ihre Angaben bearbeitet werden. Dafür verlangt das Formular nur den bestätigten
Datenschutzhinweis, keine Newsletter-Einwilligung, und keine bestätigte Adresse. Ob dieser Hinweis und die
Speicherdauer für deinen Betrieb genügen, musst du selbst klären.

## Zahlen und Umsatz

Je Quelle: Aufrufe der Bewerbung (`apply`), Bewerbungen (`applied`), geeignete (`qualified`), Aufrufe der
Vorbereitung (`prepare`), gebuchte Gespräche (`booked`) und gewonnene (`application.won`). Ein Gespräch zählt,
wenn nach der Bewerbung dieselbe Adresse einen Termin bucht (Abgleich in `mail:send` und beim Öffnen der Liste,
Bewerbungen der letzten 90 Tage). Gewonnene Bewerbungen mit Auftragswert sind im
[Ergebnis](FUNNELS.md#kosten-und-umsatz) echter Umsatz (Tag des Gewinnens); ohne solche gilt die Schätzung.

## Benachrichtigung, Aufbewahrung, Missbrauch

- Jede neue Bewerbung geht mit allen Antworten an die Benachrichtigungsadresse unter „Termine“ (ohne sie an
  `MAIL_FROM`). Text unter „E-Mails → Systemtexte“ („Benachrichtigung: neue Bewerbung“).
- Bewerbungen bleiben wie bestätigte Kontakte, bis du sie löschst, auch wenn der Funnel gelöscht wird. Das Löschen
  eines Kontakts löscht seine Bewerbungen nicht.
- Wie beim Download: 20 Versuche je Netzadresse und 3 je E-Mail-Adresse und Stunde, verstecktes Feld gegen
  Bots, nur JSON, `requestId` gegen doppeltes Absenden.

## API

| Methode und Pfad | Zweck |
| --- | --- |
| `GET /api/v1/applications/{id}` | `title`, `consentText`, `questions[]` (`id`, `label`, `kind`, `required`, `options`) |
| `POST /api/v1/applications/{id}` | `name`, `email`, `phone`, `consent`, `answers` (`{Frage-ID: Wert}`), `website` (leer), `requestId`, `origin`; `201` mit `outcome` `prepare` (`heading`, `text`, `booking`, `service`, ggf. `redirect`) oder `rejected`; `422 invalid_application` mit `fields` |
| `GET /apply/{id}` | eingebaute Bewerbungsseite |
| `GET /api/v1/admin/applications?funnel={id}` | `applications[]` (höchstens 500), `statuses` |
| `GET /api/v1/admin/applications/export?funnel={id}` | CSV |
| `POST /api/v1/admin/applications/{nr}` | `status`, `value` (Euro); Sitzung und CSRF |
| `POST /api/v1/admin/applications/{nr}/delete` | löschen |

Fragen und Texte speichert `POST /api/v1/admin/funnels/{id}` optional als `application` (`questions`, `unfitBooks`,
`rejectHeading`, `rejectText`, `prepareHeading`, `prepareText`, `service`, `pages.apply`, `pages.prepare`); Fehler
unter `apply.*` und `prepare.*`. Aufrufe zählt `POST /api/v1/downloads/{id}/views` mit `step` `apply` oder `prepare`.

## Website einbinden

Seiten aus „Inhalt“ binden wie alle Funnel-Seiten `templates/website/funnel-step.php` ein. Das Formular kommt aus
`templates/website/application.php` mit `js/applications/public.js`, die Buchung aus dem Termin-Baustein. Nach
einem Update `composer assets`.
