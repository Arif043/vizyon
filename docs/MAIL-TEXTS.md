# E-Mail-Texte

Administratoren bearbeiten unter **E-Mails → Systemtexte** (`#emails/system`) Betreff und Text der
Mails, die das CMS verschickt. So entscheidet jede Website selbst, ob sie Besucher
duzt oder siezt, und wie die Mails klingen. Speichern wirkt sofort für alle neuen
Mails; bereits im Ausgang wartende Mails bleiben unverändert.

## Bearbeitbare Mails

| Mail | Empfänger | Felder | Platzhalter |
|---|---|---|---|
| Terminbestätigung | Besucher | Betreff, Text | `{name}`, `{service}`, `{date}` |
| Erinnerung | Besucher | Betreff, Text | `{name}`, `{service}`, `{date}` |
| Absage durch Besucher | Besucher | Betreff, Text | `{name}`, `{service}`, `{date}` |
| Absage durch euch | Besucher | Betreff, Text | `{name}`, `{service}`, `{date}` |
| Absagehinweis | Besucher (in Bestätigung und Erinnerung) | Mit Absagelink, Ohne Absagelink | `{deadline}`, `{url}` (Pflicht) |
| Benachrichtigung: neue Buchung | Benachrichtigungsadresse | Betreff, Text | `{name}`, `{service}`, `{date}` |
| Benachrichtigung: Absage | Benachrichtigungsadresse | Betreff, Text | `{name}`, `{service}`, `{date}` |
| Download-Bestätigung | Besucher | Betreff, Text, Hinweis zum Newsletter, Schluss | `{title}`; im Schluss `{until}` |
| Follow-up-Reihe: Fußzeile | Kontakte einer Follow-up-Reihe ([FUNNELS.md](FUNNELS.md)) | Fußzeile | `{title}` |

Das CMS fügt selbst hinzu, was nicht bearbeitbar ist: Termindaten (Termin, Wann,
Ort, bei Benachrichtigungen auch Kontaktdaten), die Begründung einer Absage, den
Bestätigungslink des Downloads und die Kalenderdatei. Datum und Uhrzeit stehen in
der Zeitzone der Website (Allgemein → Sprache und Darstellung).

Dazu im Bewerbungs-Funnel ([APPLICATIONS.md](APPLICATIONS.md)): `application.confirm` (Bestätigung auf der
Fallstudienseite) und `application.notify` (neue Bewerbung an die Benachrichtigungsadresse, immer Deutsch).

## Sprachen und Standardtexte

Es gibt deutsche und englische Texte. Deutsche gelten für alle `de-*`-Sprachen,
englische für alle anderen. Der Dialog zeigt nur die Sprachen, die die Website
nutzt. Ein leeres Feld nutzt den Standardtext; „Standardtext einsetzen“ füllt eine
Mail wieder mit den Standardtexten. Gespeichert werden nur Abweichungen vom
Standard, spätere Verbesserungen der Standardtexte erreichen also alle Felder, die
niemand geändert hat. Die deutschen Standardtexte duzen.

## Prüfung

Unbekannte Platzhalter lehnt das CMS beim Speichern mit einem Feldfehler ab, der
Absagehinweis mit Link muss `{url}` enthalten. Betreffe sind einzeilig (bis 200
Zeichen), Texte bis 2.000 Zeichen, ohne Steuerzeichen. Absätze entstehen durch
Leerzeilen, einfache Zeilenumbrüche bleiben erhalten.

## API und Speicherung

- `GET /api/v1/admin/settings/mail-texts`: `languages`, `mails` (Felder, Platzhalter,
  Pflichtplatzhalter), `texts` (wirksame Texte je Sprache) und `defaults`.
- `POST /api/v1/admin/settings/mail-texts`: `{"language":"de","texts":{"appointment.confirmation":{"subject":"…","body":"…"}}}`.
  Fehlende Mails und Felder bleiben unverändert, leere setzen auf den Standard zurück.
  Administratorrechte und bei Cookie-Sitzungen `X-CSRF-Token` erforderlich.

Die Abweichungen liegen als JSON in `cms_website_settings.mail_texts`
(Migration `Version20261216090000`, additiv).

Verkaufs-Funnel: `sale.confirm` (Bestellbestätigung an Käufer) und `sale.notify` (Benachrichtigung), siehe [SALES.md](SALES.md).
