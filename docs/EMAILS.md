# E-Mails

Der Bereich „E-Mails“ (`#emails`, Recht `manageWebsite`) ist der eine Ort für
E-Mails. Code: `src/Feature/Email/`, Oberfläche `templates/dashboard/emails.php`
und `public/assets/js/dashboard/emails*.js`.

| Ansicht | Adresse | Inhalt |
| --- | --- | --- |
| E-Mails | `#emails`, `#emails/new`, `#emails/<id>` | wiederverwendbare E-Mails: anlegen, ändern, Vorschau, duplizieren, löschen (nur unbenutzt), „verwendet in“ |
| Systemtexte | `#emails/system` | Betreff und Text der Termin- und Download-Mails ([MAIL-TEXTS.md](MAIL-TEXTS.md)) |
| Versand | `#emails/sending` | Ausgang (wartend, gesendet, fehlgeschlagen; 100 neueste) und Sperrliste mit „Entsperren“ |
| Newsletter-Dienst | `#emails/service` | Automationen und E-Mails aus dem letzten Abruf, nur lesend |

## Eine E-Mail

Interner Name (leer: Betreff), Betreff, Text, optional ein Link-Ziel (Pfad oder
`https://`). Platzhalter: `{title}` (Name des Angebots), `{link}`. Mit Link-Ziel
steht der gemessene Link `/go/<Angebot>/<12 Zeichen der E-Mail-Kennung>` an der
Stelle von `{link}`, sonst unter dem Text; Klicks zählen je Funnel. Funnels
verweisen auf E-Mails: Eine Änderung gilt für alle noch nicht gesendeten Mails
aller Funnels, die sie nutzen. E-Mails haben keine Sprache.

Die Sperrliste speichert nur den Hash der Adresse und eine gekürzte Anzeige
(`an…@domain`, Migration `Version20270102100000`); ältere Einträge haben keine.

## API

Alle unter `/api/v1/admin/emails`, POST mit CSRF-Token.

| Methode und Pfad | Zweck |
| --- | --- |
| `GET ` | `emails[]` (`id`, `name`, `subject`, `body`, `link`, `version`, `updatedAt`, `usedIn[]`), `service` |
| `POST ` | anlegen (`name`, `subject`, `body`, `link`); Antwort `id` und Liste; `422 invalid_email` mit `fields` |
| `POST /{id}` | speichern, zusätzlich `version`; `409 email_conflict` |
| `POST /{id}/duplicate` | Kopie; Antwort `id` und Liste |
| `POST /{id}/delete` | `version`; `422 email_in_use` |
| `POST /preview` | `subject`, `body`, `link`, `title`; Antwort `subject`, `text`, `html` |
| `GET /sending?state=pending|sent|failed` | `counts`, `mails[]`, `suppressions[]` |
| `POST /sending/unblock` | `hash` oder `email`; `404 suppression_not_found` |
