# Funnels

Ein Funnel führt Besucher Schritt für Schritt von einer Quelle zum Erstgespräch:
Quelle, Eintragungsseite mit Lead-Magnet, Bestätigungs-E-Mail, Dankeseite mit
Angebot, Ziel und Follow-up-E-Mails. Vizyon zeigt ihn als Pfad verbundener
Bausteine und zählt jeden je Quelle. Jede Datei, die es gegen eine
E-Mail-Adresse gibt, ist genau ein Funnel, ebenso jede reine
Newsletter-Anmeldung ohne Datei ([unten](#newsletter-anmeldung-ohne-datei)). Grundlage ist
[DOWNLOADS.md](DOWNLOADS.md) (Dateien); die Funnel-Logik liegt in `src/Feature/Funnel/`, die
Dateiablage in `src/Feature/Download/`, Migrationen `Version20261228090000` und
`Version20261230090000`, `Version20261231100000`, `Version20261231110000` und
`Version20261231120000`, `Version20270101090000` und
`Version20270101100000` (Aufhänger), `Version20270102130000` (Verkettung),
`Version20270109090000` (Abweichungen nur noch auf Seiten mit Varianten),
`Version20270110090000` (Brückenseite entfernt),
`Version20270106090000` (Umbenennung der Tabellen; ältere Migrationen nennen die alten Namen).

Der Bereich liegt unter `/admin#funnels`.

Die Schritt-Schnittstelle der API (Quellen, Texte nach dem Eintragen, Ziel, E-Mails) bleibt:

| Schritt (Kennung in der API) | Kennung | Gehört zu | Einstellungen |
| --- | --- | --- | --- |
| Quelle | `other`, `s` + 8 Hex | Funnel | Art (`page`, `link`), Ziel, Titel |
| Lead-Magnet | `magnet` | Datei | nur lesbar |
| Landingpage | `optin` | Funnel | `hooks[]` (`id`, `name`, `channelText`, `temperature`), `hookRandom`; je Hook `url` nur lesbar |
| Nach dem Eintragen | `welcome` | Datei | `heading`, `text`, `label`, `url` |
| Bestätigungs-E-Mail | `confirm` | E-Mail-Texte | keine |
| Dankeseite mit Angebot | `thanks` | nächster Schritt | `heading`, `text`, `label` |
| Ziel | `goal` | nächster Schritt | `url` (Adresse oder `funnel:<Kennung>`) |
| Follow-up-E-Mail | `m0`, `m1`, … | Reihe | `day`, `email` (Kennung einer E-Mail, siehe [EMAILS.md](EMAILS.md)) |
| Reach-Automation | `reach` | Funnel | `automation` |
| E-Mail aus Reach | `r0`, `r1`, … | aus den Schritten der Automation | nur lesbar (`mail`, `wait`) |
| Link in E-Mail | `l` + 8 bis 16 Hex | Funnel | `title`, `target`; `url` nur lesbar |

## Vorlage, Seite, Baustein

- **Vorlage:** Felder und Design einer Seitenart. Sie kommt aus dem Code der Website (oder ist eingebaut).
- **Seite:** Adresse und Inhalte. Sie gehört einem Funnel und entsteht im Dashboard (`cms_funnel_pages`).
- **Baustein:** Station des Funnels mit ihrer Zahl.

## Die Funnel-Seite im Dashboard

Alles steht auf einer Seite, ohne Einstellungsbereich. Reiter gibt es nur für die Varianten einer Seite.

- **Kopf:** Name (direkt bearbeitbar), Schalter „Veröffentlicht“, Zeitraum, Kontakte, Menü „Mehr“ mit „Funnel löschen“.
- **Pfad:** Karten in fester Reihenfolge, je mit Symbol, Name, Zustand in einem Satz (Warnung, wenn etwas fehlt)
  und Zahl mit Quote und Richtwert (unter 30 Personen ohne Urteil). Schmal untereinander, breit links neben den Feldern.
- **Felder** des gewählten Bausteins (`#funnels/<id>/<baustein>`) mit einem „Speichern“ je Baustein.

| Baustein | Kennung | Inhalt | Seite |
| --- | --- | --- | --- |
| Landingpage bzw. Verkaufsseite | `optin`, `sales` | Vorlage, Adresse, Datei, Vorschaubild, Beschreibung, Zugang, Datenschutz bzw. Produkt; Varianten-Vergleich, Zufallsverteilung, Varianten-Reiter, Quellen und Links | `optin`, `sales` |
| Angebot direkt danach (optional) | `welcome` | `heading`, `text`, `label`, Ziel | nein |
| Upsell, Downsell (optional) | `upsell`, `downsell` | Produkt | `upsell`, `downsell` |
| Bestätigung | `confirm` | Button der Dankeseite, Hinweis zur Mail; Verkauf: Bestellungen | `thanks` |
| Bewerbung | `apply` | Fragen, Vorbereitung, Gespräch; Varianten-Reiter für die Seitenfelder | `apply` |
| Follow-up | `followup` | Reihe, Versand, Reach-Tags | nein |
| Ziel | `goal` | Ziel, „Danach“, Wertleiter, Kosten und Ergebnis | nein |

Zwischen zwei Bausteinen fügt „+“ einen optionalen Schritt ein; „Baustein entfernen“ nimmt ihn wieder weg.
**Neuer Funnel:** Art und Name wählen (Datei-Funnels mit Datei). Die Seiten entstehen mit Standardvorlagen und
Adressen aus dem Namen; der Funnel ist ein Entwurf. Beim Veröffentlichen nennt die Meldung, was noch fehlt.

Die Zahlen je Station rechnet `funnel-stations.js`, den Pfad `funnel-path.js`.

- **E-Mails:** Die Reihe ist die Kette ab der Dankeseite; nicht verbundene E-Mails sind „Entwürfe“ und werden nicht
  gesendet. „Nach oben/unten“ tauscht die E-Mail, die Tage bleiben aufsteigend an ihrem Platz.
- **Ziel:** aktiv, sobald es eine Adresse hat und der Button der Dankeseite Überschrift und Beschriftung trägt.
- **Ganz oder gar nicht:** Fehler kommen je Schritt als `<kennung>.<feld>`, etwa `m1.day`, `goal.url`.
- **Gleichzeitiges Bearbeiten:** Jeder Funnel hat eine `version`; veraltet gibt `409 funnel_conflict`.

## Seiten und ihre Adressen

- **Adresse** frei, ohne Sprachpräfix, z. B. `/checkliste`: Kleinbuchstaben, Ziffern und Bindestriche, Abschnitte mit `/`,
  höchstens 160 Zeichen, je Sprache eindeutig. Die Pfade des CMS (`/admin`, `/api`, `/assets`, `/media`, `/funnels` …) sind gesperrt.
- **Vorrang:** Seiten aus `config/website.php` und Beiträge gehen vor; ein Konflikt beim Speichern ist ein Feldfehler an `path`.
  Bei mehreren Sprachen steht das Präfix davor; ein Schrägstrich am Ende leitet mit 301 um.
- **Sichtbar** sind Seiten veröffentlichter Funnels. Die Dankeseite ist immer erreichbar (Links in E-Mails),
  jeder Funnel hat eine. In `sitemap.xml` stehen Formular-, Verkaufs- und Bewerbungsseiten.
- **Feste Systemadresse** ist nur `/funnels/unsubscribe` (Abmelden). Der Bestätigungs-Link führt auf die Dankeseite des
  Funnels, der Token steht im Fragment. Bezahl- und Bestellwege liegen unter `/api/v1/`.
- **Suchmaschinen:** je Seite `seoTitle` (leer: Überschrift) und `seoDescription`.

## Funnel-Vorlagen

Eingebaut ist je Station eine Vorlage („Standard: …“): `optin`, `thanks`, `sales`, `offer` (Upsell und
Downsell), `apply`. Eine Website ergänzt oder ersetzt sie in `config/cms.json`; `elements` folgt den Regeln von `blog.elements`:

```json
"funnelTemplates": {
  "landing": { "label": "Landingpage", "for": ["optin"], "elements": {
    "heading": { "type": "text", "label": "Überschrift", "required": true },
    "intro": { "type": "text", "label": "Einleitung", "multiline": true },
    "cover": { "type": "image", "label": "Titelbild" }
  } }
}
```

### Vertrag mit der Website

Das Template liegt unter `templates/website/funnel/<vorlage>.php`; fehlt es, rendert Vizyon die eingebaute Seite
der Station. Eine Datei mit dem Stationsnamen (etwa `funnel/optin.php`) ersetzt die eingebaute. Es bekommt die
üblichen Website-Variablen (`$pageKey` ist `vizyon_funnel_page`) und:

| Variable | Inhalt |
| --- | --- |
| `$page` | `role`, `template`, `path`, `values`, `media` |
| `$funnel` | öffentliche Sicht des Funnels (`id`, `title`, `description`, `preview`, …) und `hook` |
| `$funnelStation` | Baustein der Station (Formular, Bestätigung, Bestellung, Bewerbung): `require $funnelStation;` |
| `$funnelAssets` | Pfad der Vizyon-Assets (`css/funnels.css` nötig) |

```php
<h1><?= nl2br($escape($page['values']['heading'] ?? '')) ?></h1>
<?php require $funnelStation; ?>
```

Werte haben dieselbe Form wie Blog-Feldwerte. Formulare anderswo auf der Website binden weiter
`website/funnels.php` mit `$funnelId` ein. Beispiel: `docker/site/templates/website/funnel/`.

- Eine veröffentlichte Seite braucht ihre Pflichtfelder.
- Beim Wechsel der Vorlage bleiben Werte gleichnamiger Felder erhalten.

## Newsletter-Anmeldung ohne Datei

„Neuer Funnel“ → „Nur Newsletter-Anmeldung“
(`#funnels/new/newsletter`) legt ein Angebot ohne Datei an (`newsletterOnly`). Die Art
wird beim Anlegen festgelegt und lässt sich nicht ändern.

- Sie ist immer ein Newsletter-Tausch ohne Datei: E-Mail-Adresse, Pflicht-
  Zustimmung zum Newsletter (Häkchen oder Anmelden per Button), Datenschutz-
  hinweis, Double-Opt-in. Zustimmungstexte werden wie sonst gespeichert.
- Der Funnel hat keinen Lead-Magneten; alle anderen Schritte, Quellen,
  Links, Reach-Schritte, Follow-up-Reihe und Übergabe an den Versanddienst
  (Notiz `Newsletter: <Titel>`) gelten wie bei Dateien.
- Die Bestätigungs-E-Mail hat eigene Texte („E-Mails → Systemtexte →
  Newsletter-Bestätigung“). Die Seite hinter dem Link bestätigt nur; es gibt
  keinen Download. Danach erscheint das Angebot der Dankeseite.
- Auf der Website: das Partial `templates/website/funnels.php` mit
  `$funnelsKind = 'newsletter'` zeigt die Anmeldungen der Sprache, mit
  `$funnelId` eine bestimmte. Ohne beides listet der Download-Baustein
  keine Anmeldungen. Die Seiten funktionieren wie bei Dateien.

## Bewerbung

Der dritte Typ neben Lead-Magnet und Newsletter-Anmeldung ist der Bewerbungs-Funnel mit den Schritten Bewerbung,
Vorbereitung und Gespräch statt des Ziels: [APPLICATIONS.md](APPLICATIONS.md).

## Nach dem Eintragen

Direkt nach dem Absenden ist die Aufmerksamkeit am größten. Der Baustein zeigt
den Hinweis, die E-Mail zu bestätigen, und darunter das Angebot aus dem Schritt
„Nach dem Eintragen“ (`heading`, `text`, `label`, `url`), bei Dateien und bei
Anmeldungen. Alle Felder leer: nur der Hinweis. Sonst sind Überschrift, Button
und Ziel nötig; Ziele sind wie beim Funnel-Ziel ein Pfad der Website oder eine
`https://`-Adresse.

Der Schritt ist ein Seitenzweig neben der Bestätigungs-E-Mail. Er zählt den
ersten Klick je abgesendetem Formular, je Quelle und Zeitraum; der Anteil bezieht
sich auf die Eingetragenen. Gezählt werden Tagessummen ohne Cookie, Adresse oder
Besucherprofil, mit demselben Stundenbudget je Netzadresse wie Formularaufrufe.
Wer die Seite neu lädt und erneut absendet, zählt erneut. Wie das Formular
braucht der Schritt JavaScript.

## Wer die Follow-ups verschickt

Je Funnel steht im Baustein „Follow-up“ unter „Versand“, wer die Follow-up-E-Mails verschickt. Der
Anzeigename des Dienstes kommt aus `NewsletterGateway::name()`.

- **Follow-up verschickt Vizyon** (Standard, auch für alle bestehenden
  Funnels): Vizyon sendet die Reihe aus dem Follow-up.
- **Follow-up verschickt der Newsletter-Dienst (Hostinger Reach):** Vizyon
  sendet für diesen Funnel keine Reihe. Die E-Mails bleiben mit ihrer
  Reihenfolge gespeichert. Die Automation baust du im
  Dienst; ausgelöst wird sie dort über den Tag des Funnels.

Beim Wechsel zum Dienst gilt:

- Bereits geplante E-Mails werden mit dem Speichern verworfen
  (`seriesNextAt` wird geleert), auch für laufende Reihen. Zurückwechseln
  setzt sie nicht fort.
- Kontakte, die während dieser Zeit bestätigen, werden als übergeben gemerkt
  (leerer `unsubscribeSeed`). Auch ein späterer Klick auf ihren Link startet
  keine Reihe von Vizyon. Wer erst nach dem Zurückwechseln bestätigt, bekommt
  die Reihe.
- E-Mails, die schon in der Versandwarteschlange liegen (Wiederholung,
  `MAIL_HOURLY_LIMIT`), gehen noch hinaus.
- Bestätigungs-E-Mail (Double-Opt-in), Download-Link und Terminmails verschickt
  weiterhin Vizyon.
- Der Wechsel wird abgelehnt, solange der Dienst nicht eingerichtet ist oder das
  Angebot keine Newsletter-Einwilligung hat. Fällt die Einrichtung später weg,
  meldet der Funnel es; die Einstellung bleibt, und niemand bekommt
  Follow-ups.

Vizyon kann nicht sehen oder verhindern, was im Dienst selbst automatisiert ist.
Sendet Vizyon, darfst du im Dienst keine Follow-up-Automation für dieselben
Kontakte starten: Auch dann werden bestätigte Newsletter-Kontakte übertragen.

## Tags je Funnel

Im Baustein „Follow-up“ unter „Versand“, sichtbar, wenn der Dienst die Follow-ups
verschickt: bis zu 5 Namen mit je 50 Zeichen. Bestätigte Newsletter-Kontakte
dieses Funnels bekommen sie zusätzlich zu `REACH_TAG_UUIDS`. Unbekannte Namen
legt Reach beim Übertragen an (`POST …/profiles/{profile}/tags`, vorhandene
werden wiedergefunden). Dafür ist `REACH_PROFILE_UUID` nötig; fehlt er, pausiert
die Übertragung aller Kontakte. Sendet Vizyon und sind noch Tags gespeichert,
werden sie weiter übertragen; „Versand“ nennt sie und bietet „Tags entfernen“.

Vorhandene Tags zur Auswahl holt `vizyon mail:send` zusammen mit den Zahlen
(`GET …/profiles/{profile}/tags`); das Dashboard ruft Reach nie selbst auf.
Schlägt nur dieser Abruf fehl, bleibt die alte Liste.

**Nicht rückwirkend:** Kontakte, die schon übertragen sind, bekommen neue oder
geänderte Tags nicht. Fordert dieselbe Adresse ein anderes Angebot an, wird sie
mit dessen Tags erneut übertragen. Ob Reach dabei die Tags eines vorhandenen
Kontakts ergänzt und ob das eine Automation „Tag hinzugefügt“ auslöst, ist nicht
gegen die echte API geprüft. Vor dem Einsatz mit einer Testadresse prüfen.

## Zahlen und Links aus E-Mails

Verschickt der Dienst die Follow-ups, zeigen zwei Teile im Funnel, wer klickt
und wo abgesprungen wird.

### Links messen (unabhängig vom Anbieter)

1. Im Follow-up „Link hinzufügen“, Namen und Ziel eintragen (Pfad wie `/termin`
   oder `https://…`), speichern. Höchstens 20 je Funnel.
2. „Adresse kopieren“ und diese Adresse
   (`WEBSITE_ORIGIN/go/<Datei>/<Link>`) in der E-Mail in Reach verwenden.
3. Die Liste zeigt die Klicks im gewählten Zeitraum.

`GET /go/{funnel}/{link}` zählt und antwortet mit `302` auf das gespeicherte
Ziel, nie auf etwas aus der Anfrage. Gezählt wird nur für veröffentlichte
Dateien und bis zu 120 Aufrufen je Netzadresse und Stunde (gemeinsam mit den
Formularaufrufen); gespeichert werden Tagessummen je Link, keine Adresse, kein
Cookie, kein Kontakt. Virenscanner und Mail-Programme, die Links vorab öffnen,
können die Zahlen erhöhen; ein Klick ist kein Mensch.

### Zahlen aus Reach

Voraussetzung: `REACH_API_TOKEN` und `REACH_PROFILE_UUID`. `vizyon mail:send`
holt höchstens alle 15 Minuten die Automationen (bis 200), je Automation ihre
Schritte, ihre E-Mails (bis 200) und je E-Mail die Statistik und speichert den Stand
(`cms_newsletter_reports`). Das Dashboard ruft Reach nie selbst auf. Schlägt
der Abruf fehl, bleibt der alte Stand und die Ausgabe von `mail:send` nennt
den Grund.

Verschickt der Dienst die Follow-ups, wählt man im Follow-up (oder unter
„Versand“) die Automation. Ihre E-Mails erscheinen in der Reihenfolge der
Automation, jede mit der Wartezeit davor („sofort“, „nach 1 Tag“; Summe der
Pausen seit der E-Mail davor). Angezeigt werden höchstens 10; hat die Automation
mehr, sagt es das Seitenfeld.
Angenommen wird, dass eine E-Mail zu genau einer Automation gehört. Andere
Schritte (etwa Verzweigungen) wertet Vizyon nicht aus; die E-Mails stehen in der
Reihenfolge von `step_order`.

Das Follow-up nennt auch den Auslöser: „Startet, wenn ein Kontakt in ein Segment
kommt“ oder „Startet bei jedem neuen Kontakt“. Hat eine aktive Automation den
zweiten, warnt „Versand“: Jeder übertragene Kontakt
bekommt diese Automation zusätzlich.

Nach dem Update fehlen die Schritte, bis `mail:send` neu abgerufen hat
(höchstens 15 Minuten); solange zeigt die Seitenleiste einen Hinweis. Schlägt
der Abruf der Schritte einer Automation fehl, bleibt der ganze alte Stand.

Die frühere Zuordnung von Hand (`settings.mails` im Schritt `reach`) gibt es
nicht mehr: Gespeicherte Listen werden ignoriert und beim nächsten Speichern
entfernt, gesendete Listen ebenfalls ignoriert. Eine Migration ist nicht nötig.

- Automation: gestartet, in Arbeit, fertig, fehlgeschlagen.
- E-Mail: gesendet, geöffnet, geklickt, abgemeldet, unzustellbar (je Kontakt
  einmal).
- Das sind Gesamtzahlen seit Beginn, unabhängig vom Zeitraum und nicht je
  Quelle. Eine Quote gibt es deshalb nur zwischen den E-Mails der Automation
  („haben auch diese E-Mail bekommen“; wer noch wartet, zählt nicht mit).
- Geöffnet-Zahlen hängen davon ab, ob das Mail-Programm Bilder lädt.

## Newsletter-Tausch

Bei „Gegen Newsletter-Anmeldung“ ist die Datei das Dankeschön für die
Newsletter-Anmeldung (`newsletterExchange: true`):

- Das Formular hat ein einziges Pflicht-Häkchen mit dem Newsletter-Text, z. B.
  „Ja, ich melde mich zum Newsletter an und erhalte den Ratgeber als
  Dankeschön.“ Der Datenschutzhinweis steht als Text darunter, ohne eigenes
  Häkchen. Der Button heißt „Anmelden und Link anfordern“.
- Der Server lehnt Anforderungen ohne `newsletter: true` ab
  (`422`, Feld `newsletter`); `consent` ist hier nicht nötig.
- Die Mail sagt zusätzlich, dass die Bestätigung auch für den Newsletter gilt.
  Erst der Download über den Link bestätigt Adresse und Anmeldung
  (Double-Opt-in); danach geht der Kontakt an Hostinger Reach.
- Gespeichert werden wie sonst Newsletter-Text, Datenschutzhinweis und
  Zeitpunkte als Nachweis.

### Anmelden per Button

Optional (`signUpByButton: true`, nur beim Newsletter-Tausch) hat das Formular
kein Häkchen: E-Mail-Feld und Button „Kostenlos anfordern“ stehen nebeneinander,
das Feld trägt den Platzhalter „E-Mail-Adresse“ (das Label bleibt für
Screenreader). Darunter stehen klein der Newsletter-Text, der
Datenschutzhinweis und der Link zur Datenschutzerklärung
(`.funnel-terms`). Wer absendet, meldet sich an; das Widget schickt
`newsletter: true`, der Server prüft wie sonst. Gespeichert werden dieselben
Texte als Nachweis, bestätigt wird weiter über den Link per E-Mail. Der
Newsletter-Text muss deshalb klar sagen, dass man den Newsletter bekommt, z. B.
„Du bekommst zusätzlich meinen Newsletter. Abmeldung jederzeit möglich.“
Migration `Version20261215090000`.

Rechtlich ist das eine Grauzone (Kopplungsverbot, Art. 7 Abs. 4 DSGVO).
Sicherer ist „Gegen E-Mail-Adresse“ mit freiwilligem Newsletter-Häkchen. Der
Newsletter-Text sollte klar sagen, dass man sich für den Newsletter anmeldet,
was er enthält, dass die Datei das Dankeschön ist und dass Abmelden jederzeit
geht. Das Dashboard weist bei der Auswahl darauf hin.



## Hostinger Reach (Newsletter)

Vizyon spricht den Newsletter-Dienst nur über die Schnittstelle
`Vizyon\Feature\Mail\Service\NewsletterGateway` an; `HostingerReach` im Mail-Feature ist
die einzige Klasse, die Hostinger kennt, und wird in `src/Feature/Mail/dependencies.php`
eingesetzt. Kontakte stehen immer in Vizyons Datenbank. Ohne `REACH_API_TOKEN` bleiben sie
nur dort; nichts wird übertragen.

Vizyon verschickt nur die Mails mit dem Download-Link (und die Termin-Mails).
Newsletter verschickt Hostinger Reach. Dafür überträgt `vendor/bin/vizyon mail:send`
bei jedem Lauf bis zu 50 Kontakte nach Reach, die

- die Newsletter-Checkbox angehakt und
- ihre Adresse über den Download-Link bestätigt haben.

Wer nur die Datei anfordert, kommt nicht nach Reach. Übertragen werden die
Adresse und als Notiz `Download: <Titel>` (höchstens 75 Zeichen), dazu die Tags
aus `REACH_TAG_UUIDS` und die Tags der Datei (siehe „Tags pro Datei“). Der Nachweis der Einwilligung (Texte, Zeitpunkte) bleibt in
Vizyon. Bei der ersten Einrichtung werden auch ältere bestätigte
Newsletter-Kontakte übertragen.

Einrichtung in der `.env`:

| Variable | Bedeutung |
| --- | --- |
| `REACH_API_TOKEN` | API-Token aus hPanel → Konto → API. Leer: keine Übertragung. |
| `REACH_PROFILE_UUID` | Optional, Reach-Profil (`GET /api/reach/v1/profiles`); leer nutzt das Standardprofil. |
| `REACH_TAG_UUIDS` | Optional, UUIDs vorhandener Reach-Tags, kommagetrennt. |

### Tags pro Datei

Jede Datei kann bis zu 5 Tag-Namen haben (je höchstens 50 Zeichen, im Dashboard
durch Komma getrennt), z. B. „Thema KI-Automatisierung“. Newsletter-Kontakte
dieser Datei bekommen sie in Reach zusätzlich zu `REACH_TAG_UUIDS`. So startet
in Reach eine Automation über das Segment des Tags, etwa eine Themen-Reihe.

- Die Tags stellt man nur im Baustein „Follow-up“ unter „Versand“ ein,
  mit Auswahl der schon vorhandenen, solange der Dienst die Follow-ups
  verschickt. Dort wird außerdem festgelegt, ob Vizyon oder der Dienst die
  Follow-ups verschickt: [FUNNELS.md](FUNNELS.md#wer-die-follow-ups-verschickt).
- Kontakte, die schon übertragen sind, bekommen geänderte Tags nicht
  nachträglich.

- Vizyon sucht die Tags beim Übertragen per Name
  (`POST /api/reach/v1/profiles/{profil}/tags`) und legt fehlende an; Groß- und
  Kleinschreibung zählen nicht. Die UUIDs merkt sich ein Lauf.
- Dafür ist `REACH_PROFILE_UUID` Pflicht. Fehlt es, weist das Dashboard am Feld
  darauf hin, dass Reach mit API-Token und Profil eingerichtet sein muss,
  und der Lauf pausiert beim ersten Kontakt mit Tags mit „Für Tags pro Download
  REACH_PROFILE_UUID setzen.“
- Die Tags kommen aus der Datei zum Zeitpunkt der Übertragung. Ist die Datei bis
  dahin gelöscht, geht der Kontakt ohne ihre Tags an Reach.
- Ob Reach einem schon vorhandenen Kontakt neue Tags hinzufügt, wenn er eine
  zweite Datei anfordert, ist in der Reach-API nicht beschrieben; in Reach
  prüfen.

Ist in Reach das Double-Opt-in eingeschaltet, schickt Reach dem Kontakt nach der
Übertragung zusätzlich eine eigene Bestätigungsmail. Bis zum Klick steht er dort
auf „ausstehend“. Ist es ausgeschaltet, ist der Kontakt sofort aktiv. In beiden
Fällen hat Vizyon die Adresse vorher per Download-Link bestätigt.

Fehler: Ist Reach nicht erreichbar oder lehnt es das Token ab (z. B. `401`,
`429`, `5xx`), pausiert der Lauf und versucht es in der nächsten Minute erneut.
Lehnt Reach eine einzelne Adresse ab (`422`), wird sie nicht erneut versucht,
bis dieselbe Adresse den Newsletter neu anfordert. Die Kontaktliste zeigt in der
Spalte Newsletter „in Reach“, „wird an Reach übertragen“ oder „von Reach
abgelehnt“, sobald ein Token gesetzt ist.

Löschen: Ein Kontakt, der in Vizyon gelöscht wird, bleibt in Reach. Abmeldungen
und Löschanfragen deshalb auch in Reach bearbeiten; Reach verwaltet den
Abmeldelink des Newsletters.

## Schutz vor Missbrauch

- Höchstens 20 Anforderungen je Netzadresse und 3 je Empfänger pro Stunde
  (`429 funnel_rate_limit`); Zähler unter `var/visitor-limits`.
- Dieselbe `requestId` verschickt keine zweite Mail; das Formular nutzt sie nach
  `5xx` oder `429` erneut.
- Ein ausgefülltes Honeypot-Feld bekommt eine stille Erfolgsmeldung.
- Tokens: 32 Zufallsbytes, gespeichert wird nur der SHA-256-Hash. Eine neue
  Anforderung derselben Adresse ersetzt den alten Link.
- CSV-Zellen, die mit `= + - @` oder Steuerzeichen beginnen, bekommen ein `'`.

## Quellen und Zahlen

Eine Quelle ist ein Kampagnenlink (`link`, Ziel ist der Wert von `utm_source`)
oder eine Seite der Website (`page`, Ziel ist ihr Pfad, etwa ein Blogbeitrag
mit dem Formular). Ein Kampagnenlink gewinnt vor der Seite; alles andere zählt
unter „Direkt und andere Wege“ (`other`). Die Zuordnung geschieht beim Aufruf
des Formulars und bei der Anfrage; ein Kontakt behält seine erste Quelle
(`originKey`).

`stats` nennt je Quelle, wie viele Menschen jeden Schritt erreicht haben:
die Quelle selbst und `optin` (Aufrufe des Formulars), `confirm` (eingetragen),
`welcome` (Klicks nach dem Eintragen), `thanks` (bestätigt), `goal` (weitergeklickt), `m0` … (Kontakte, die diese
E-Mail bekommen haben). `booked` nennt die gebuchten Termine je Quelle. Zahlen
einer gelöschten Quelle zählen als `other`; Zahlen von vor der Zählung je Quelle
ebenfalls. Quoten und den nächsten Schritt rechnet das Dashboard aus diesen Zahlen.

## Entscheidungen

- **Stufe für Stufe:** Jede Datei gegen E-Mail-Adresse ist ein Funnel. Freie
  Dateien haben keinen: ohne Formular gibt es nichts zu messen. Sie können aber
  einen nächsten Schritt zeigen.
- **Kein Besucherprofil:** Kein Cookie, kein Speicher im Browser, keine Kennung.
  Aufrufe des Formulars sind Tagessummen je Datei. Alles Weitere hängt am
  Kontakt, der seine Adresse selbst angegeben hat.
- **Ein nächster Schritt:** Die Seite nennt nur die wichtigste offene Sache,
  nicht alle Schwächen zugleich. Richtwerte: Eintragung ab 20 %, Bestätigung ab
  60 %, Klick zum Ziel ab 10 %. Unter 30 Personen in der Station davor gibt es
  kein Urteil.
- **Follow-up nur mit Einwilligung:** Die Reihe geht nur an Kontakte, die das
  Newsletter-Häkchen gesetzt und ihre Adresse bestätigt haben. Der Text der
  Einwilligung sollte weitere E-Mails zum Thema der Datei nennen.
- **Versandgrenze des Postfachs:** Die Reihe geht über das SMTP-Postfach der
  Installation. Begrenzt der Anbieter die Menge pro Stunde (Hetzner Webhosting:
  500), setzt `MAIL_HOURLY_LIMIT` in der `.env` eine Obergrenze etwas darunter.
  Vizyon verschickt dann innerhalb von 60 Minuten nie mehr; der Rest wartet in
  der Warteschlange und geht mit einem späteren Lauf von `mail:send` hinaus,
  die älteste E-Mail zuerst. `mail:send` meldet, wenn die Grenze erreicht ist.
  Leer oder `0`: keine Grenze. Rundmails an alle Kontakte verschickt Vizyon
  nicht; dafür stehen die Newsletter-Kontakte zusätzlich in Hostinger Reach.
- **Rückmeldungen des Versanddienstes:** Meldet der Dienst eine Adresse als
  endgültig unzustellbar, endet die Reihe dieses Kontakts, und Vizyon schickt an
  die Adresse gar keine E-Mail mehr (auch keine Bestätigung oder Terminmail).
  Eine Spam-Beschwerde oder eine Abmeldung beim Dienst zählt wie die Abmeldung
  über den Link in der E-Mail. Einrichtung: `MAIL_FEEDBACK_TOKEN` in der `.env`
  auf ein Geheimnis aus 32 bis 128 Zeichen (Buchstaben, Ziffern, `-`, `_`)
  setzen und beim Dienst als Webhook-Adresse
  `https://<website>/api/v1/mail/feedback/<MAIL_FEEDBACK_TOKEN>` eintragen, bei
  Mailjet für die Ereignisse bounce, blocked, spam und unsub. Ohne Token gibt
  es die Adresse nicht. Vizyon speichert in der Liste nur den Hash der Adresse
  (Tabelle `cms_mail_suppressions`, Migration `Version20261231090000`). Der
  Dienst steht hinter der Schnittstelle `DeliveryFeedback` im Mail-Feature;
  `MAIL_FEEDBACK_PROVIDER` wählt ihn (heute nur `mailjet`). Andere Features
  reagieren über `DeliveryListener` mit dem Container-Tag `mail.feedback`.
- **Ein Absender je Funnel:** Vizyon oder der Versanddienst, siehe
  [oben](#wer-die-follow-ups-verschickt). Eine Abmeldung in Vizyon stoppt die
  Reihe und die Übertragung nach Reach; ein Kontakt, der schon in Reach steht,
  wird dort nicht entfernt.

## Nächster Schritt

Im Dashboard sind das die Karten „Dankeseite“ und „Ziel“. Überschrift, Text, Beschriftung des Buttons und Ziel: ein Pfad der Website wie
`/termin` (mit `APP_BASE_PATH` davor) oder eine Adresse mit `https://`. Der Block erscheint auf
`/downloads/confirm`, sobald der Download begonnen hat. Der erste Klick je
Kontakt zählt als Stufe „Nächsten Schritt geklickt“. Bei freien Dateien
erscheint der Block im Baustein unter dem Link, sobald er benutzt wurde; gezählt
wird dort nichts.

## Follow-up-E-Mails

Die E-Mails stehen im Follow-up in ihrer Reihenfolge. Je Schritt: Tag (0 bis 90, aufsteigend) und eine E-Mail aus dem Bereich „E-Mails“ (Betreff, Text, optional ein gemessener Link, [EMAILS.md](EMAILS.md)). Tag 0 ist der Start
der Reihe; danach zählt der Abstand zur E-Mail davor, mindestens ein Tag. Fällt
der Cron aus oder startet ein alter Kontakt die Reihe, kommen die E-Mails
deshalb nacheinander und nie mehrere auf einmal.
`{title}` wird zum Titel der Datei, Adressen mit `https://` werden zu Links,
sonst bleibt alles Text.

- Die Reihe startet mit dem Download über den E-Mail-Link, je Kontakt einmal.
- Wer sich abgemeldet hat und später das Häkchen erneut setzt, ist nach der
  Bestätigung des neuen Links wieder Newsletter-Kontakt (Reach, Export). Die
  Reihe beginnt nicht noch einmal.
- `vendor/bin/vizyon mail:send` verschickt fällige E-Mails (höchstens 50 je Lauf).
- Unter jeder E-Mail stehen die Fußzeile aus „E-Mails → Systemtexte“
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

## Aufhänger

Der Aufhänger ist die Botschaft, mit der du auf das Angebot aufmerksam machst
(Anzeige, Beitrag, Betreff, Überschrift). Ein Angebot testet man mit mehreren, und
die Seite muss halten, was der Aufhänger versprochen hat. Quelle (woher) und
Aufhänger (welche Botschaft) sind unabhängig voneinander.

- Je Funnel 1 bis 10 Aufhänger in fester Reihenfolge: feste Kennung (8 Hex) und interner Name. Der erste ist der **Standard**.
- **Varianten:** Im Dashboard ist jeder Aufhänger eine Variante der Landingpage (bei Verkaufs-Funnels der
  Verkaufsseite): ein Reiter „Standard“ und je weiterem Aufhänger einer. Der Reiter zeigt Name, Text draußen,
  Temperatur, Link, „Variante löschen“ und die Felder, wie diese Variante sie zeigt.
- **Abweichungen (A/B-Tests):** Inhalte stehen auf der Seite. Eine Variante speichert je Seite nur, was
  anders ist (`variants[<Kennung>]`). Geerbte Felder sind gedämpft und mit „wie Standard“ beschriftet, geänderte
  mit „Abweichung“ und „Zurück zum Standard“; ein leeres Feld zeigt den Wert der Seite.
- **Nur diese Seiten haben Varianten:** Landingpage bzw. Verkaufsseite und Bewerbungsseite.
  Dankeseite und Angebote sehen für alle gleich aus; dort gesendete `variants` werden verworfen.
- **Eigene Adresse je Aufhänger:** Adresse der Seite mit `?h=<Kennung>`, kombinierbar mit Kampagnen:
  `…/checkliste?h=1a2b3c4d&utm_source=linkedin`. „Adresse kopieren“ braucht `WEBSITE_ORIGIN`. Unbekannte
  Kennungen zeigen ohne Fehler den Standard. Die Seite rendert die Texte auf dem Server.

- **Draußen:** Je Aufhänger stehen außerdem der **Text draußen** (`channelText`,
  höchstens 2000 Zeichen: Anzeige, Beitrag oder E-Mail, zum Kopieren) und die
  **Temperatur** der Leser. Temperaturen:
  `hot` (kennt dich schon, etwa die eigene Liste), `warm` (folgt jemandem, der
  dich empfiehlt, oder kennt das Thema), `cold` (kennt dich noch nicht; beim
  Problem beginnen), leer heißt offen. Vizyon verschickt oder postet den Text nicht.
- **Vergleich:** Über den Reitern stehen alle Varianten mit Aufrufen, Eingetragen, Quote, Bestätigt und Ziel.
  Eine Variante ohne Abweichung ist erlaubt (nur anderer Text draußen), ihr Reiter sagt das.

- **Ohne Aufhänger-Link** sieht man den Standard. Mit „Besucher ohne
  Aufhänger-Link zufällig auf alle Aufhänger verteilen“ (`hookRandom`) wird bei
  jedem Seitenaufruf neu gezogen, ohne Cookie; wer neu lädt, kann also einen
  anderen sehen. Solche Seiten dürfen nicht als Ganzes im Cache liegen. Das gilt
  auch für Seiten, die nur auf `?h=` reagieren: der Cache muss die Query beachten.
- `$funnel['hook']` nennt den gezeigten Aufhänger; das Core-Partial gibt ihn
  als `data-hook` an den Baustein, damit Aufruf und Eintragung zusammenpassen.
  **Formulare an anderer Stelle** (Beitrag, Popup, Startseite) zählen für den
  Aufhänger, den das Download-Feld nennt (siehe
  [Download in Beiträgen und Abschnitten](DOWNLOADS.md#download-in-beiträgen-und-abschnitten)),
  sonst für den Standard, auch wenn die Adresse dort `?h=` trägt: diese Seiten
  zeigen die Texte des Aufhängers nicht.
- **Zahlen:** je Aufhänger Aufrufe, Eingetragen (mit Quote), Bestätigt und Ziel als
  Tagessummen, ohne Cookie und Besucherkennung. Ein Kontakt behält den Aufhänger
  seiner ersten Anfrage. Die beste Eintragungsrate wird erst markiert, wenn
  mindestens zwei Aufhänger je 30 Aufrufe haben; darunter steht „noch zu wenig
  Daten“. Das ist kein Signifikanztest. „Nachverfolgen“ filtert auch diese Zahlen.
- **Entfernen:** Die bisherigen Zahlen zählen beim Auswerten für den jeweils ersten
  Aufhänger. Seine Adresse zeigt dann den Standard. Den Standard selbst kann man im Dashboard weder löschen noch
  umsortieren. Über die API erbt nach dem Entfernen des ersten der nächste.
### Kaltes Publikum: Beitrag statt Brückenseite

Kalte Leser lesen oft erst etwas, bevor sie sich eintragen. Dafür braucht der Funnel keinen eigenen Baustein:
Ein Blogbeitrag oder eine normale Seite erklärt das Problem.

- Entweder verlinkt der Beitrag die Landingpage samt `?h=<Kennung>`; der Link des Aufhängers zeigt immer dorthin,
- oder das Formular steht direkt im Beitrag (Download-Feld mit `<funnel>:<aufhänger>`, siehe
  [Download in Beiträgen und Abschnitten](DOWNLOADS.md#download-in-beiträgen-und-abschnitten)). Aufrufe und
  Eintragungen zählen dann für diesen Aufhänger. Für kalte Leser ist dann die Adresse des Beitrags der Link.

Die Quelle liest der Baustein wie überall aus `utm_source` oder dem Verweis (unten).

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

## Danach, Verkettung und Wertleiter

### Nach dem Follow-up

Der Schritt „Danach“ (`after`: `kind`, `funnel`, `tag`) sagt, was nach der letzten
E-Mail der Reihe passiert. Er greift in `mail:send`, sobald diese E-Mail
eingereiht wird, nicht rückwirkend für schon beendete Reihen.

- **Nichts** (`kind` leer, Standard).
- **Nächster Funnel** (`funnel`): Vizyon legt den Kontakt beim anderen Funnel an,
  ohne Formular und ohne neue Bestätigung, mit den Einwilligungstexten, die er
  gesehen hat. Dessen Reihe startet frühestens am nächsten Tag. Verschickt dort
  der Newsletter-Dienst, geht der Kontakt mit den Tags jenes Funnels an ihn.
  Nur bestätigte Kontakte mit Newsletter-Einwilligung, die bei keinem Funnel
  abgemeldet und nicht gesperrt sind. Jede Adresse kommt in jeden Funnel
  höchstens einmal; ein Funnel ohne Reihe oder im Entwurf nimmt niemanden auf.
  Beim Speichern wird ein Kreis abgelehnt. Der Abmeldelink eines so
  verschobenen Kontakts meldet die Adresse bei allen Funnels ab.
- **Laufende E-Mails** (`broadcast`, `tag`): Der Kontakt wird mit diesem Tag
  (und den Tags des Funnels) noch einmal an den Newsletter-Dienst übertragen.
  Rundmails verschickt nur der Dienst. Ist er nicht eingerichtet, bleibt der
  Kontakt vorgemerkt, und der Schritt weist darauf hin. Ob Reach bei einem
  vorhandenen Kontakt Tags ergänzt, ist nicht gegen die echte API geprüft
  (siehe [Tags je Funnel](#tags-je-funnel)).
- Endet die Reihe vorher (Buchung, Abmeldung, entfernte E-Mail), passiert
  nichts. Verschickt der Newsletter-Dienst die Reihe, regelt er das Ende selbst;
  Vizyon erfährt nicht davon.

### Auf einen anderen Funnel zeigen

Ziel, Angebot nach dem Eintragen und Dankeseite wählen statt einer Adresse einen
Funnel derselben Sprache. Gespeichert wird `funnel:<Kennung>` in `url`; Besucher
bekommen die Formular- bzw. Verkaufsseite jenes Funnels mit
`?utm_source=funnel-<Kennung des Absenders>`. Ist der andere Funnel gelöscht, im
Entwurf oder ohne Seite, erscheint kein Button. Die Dankeseite führt immer zum
Ziel; beide Felder ändern denselben Wert.

**Übergänge** sind die Tagessummen des Zielfunnels mit dem Absender als Herkunft:
Besucher, Eingetragene, Bestätigte und übernommene Kontakte (`handovers`, aus
„Danach“). Übernommene zählen nicht in die Stufen und Quoten des Zielfunnels.
Beide Funnels zeigen die Übergänge, der Zielfunnel als „aus Funnel …“.

### Wertleiter

Jeder Funnel hat eine Stufe `lead` (Standard), `entry`, `core` oder `premium` und
optional einen Preis in Euro (Baustein „Ziel“ → „Wertleiter“). Die Ansicht
`#funnels/ladder` zeigt die Stufen von oben nach unten (Lead unten), die Funnels
je Stufe, ihre Übergänge mit Zahlen und leere Stufen als Hinweis.

`POST /api/v1/admin/funnels/{id}` nimmt dazu optional `ladder` (`stage`, `price`)
und `after` (`kind`, `funnel`, `tag`); Fehler unter `ladder.*`, `after.*`,
`goal.url`, `welcome.url`. `GET` liefert je Funnel `ladder`, `after`,
`transitions` (`out`, `in`: `id`, `name`, `via`, `views`, `requests`,
`confirmations`, `handovers`) und einmal `targets`. Daten: `cms_funnels.plan`,
`cms_funnel_contacts.handedFrom` und `afterTag`,
`cms_funnel_days.handovers`.

## Kosten und Umsatz

Ob sich ein Funnel trägt, zeigt die Kostenzeile im Baustein „Ziel“
(`#funnels/<id>/result`) und in der Liste die Spalten „Kosten“ und „Urteil“.

- **Erfassen:** Kosten je Eintrag mit Betrag, Von, Bis, optional Quelle,
  Aufhänger und Notiz (höchstens 200 je Funnel). Dazu der durchschnittliche
  Auftragswert, die Abschlussquote (Gespräch zu Auftrag, in Prozent) und welches
  Ziel zählt: gebuchter Termin (Standard) oder Klick zum Ziel. Gespeichert wird
  getrennt vom Funnel; Beträge in EUR.
- **Zeitraum:** Von jedem Eintrag zählt der Anteil seiner Tage, der im gewählten
  Zeitraum liegt. Tage sind UTC-Tage, beide Enden zählen mit.
- **Zahlen:** Kosten je Kontakt (eingetragen), je bestätigtem Kontakt, je
  Anfrage/Termin, je Kunde (CPA) und Umsatz je Kunde (AOV), insgesamt, je Quelle
  und je Aufhänger. Je Quelle und Aufhänger zählen nur Einträge, die sie nennen.
- **Urteil:** „Trägt sich“, wenn die Kosten je Kunde unter dem Umsatz je Kunde
  liegen, sonst „Trägt sich nicht“. Unter 5 erreichten Zielen und 30 bestätigten
  Kontakten heißt es „Zu wenig Daten“. Ohne Kosten oder ohne Auftragswert und
  Quote gibt es kein Urteil. Richtwert: Kosten je Anfrage unter 100.
- **Schätzung:** Kunden = erreichte Ziele × Quote, Umsatz = Kunden × Auftragswert;
  so gekennzeichnet (`estimated`).
- **Echte Umsätze:** Ein Funnel-Typ mit Aufträgen registriert einen
  `RevenueSource` mit dem Container-Tag `funnel.revenue`. Er bekommt
  `RevenueQuery` (Funnel, Von, Bis, Quellen, Aufhänger, Ziele) und liefert
  `Revenue` (Zeilen je Quelle und Aufhänger mit Kunden und Umsatz in Cent) oder
  `null`; die erste Antwort gilt.
- **Entfernte Quellen und Aufhänger:** Ihre Kosten zählen wie ihre Zahlen für
  „other“ beziehungsweise den ersten Aufhänger.

`POST /api/v1/admin/funnels/{id}/economics?days=30` (Sitzung und CSRF) ersetzt
alles: `revision`, `basis` (`booking`|`click`), `value` (Betrag oder leer),
`rate` (0 bis 100 oder leer), `costs[]` (`id` optional, `source`, `hook`,
`amount`, `from`, `to`, `note`). Antwort `days` und `economics`; `409
funnel_conflict` bei veralteter `revision`, `422 invalid_economics` mit `fields`.
Jeder Funnel in `GET /api/v1/admin/funnels` trägt `economics`: `currency`,
`revision`, `estimated`, `settings`, `costs`, `summary` sowie `sources` und
`hooks` (je Kennung). Eine Zeile hat `cost`, `contacts`, `confirmed`, `goals`,
`customers`, `revenue`, `perContact`, `perConfirmed`, `perGoal`, `cpa`, `aov`,
`verdict` (`pays`, `loses`, `few`, `nocost`, `novalue`) und `goalOk`.
Migration `Version20270102120000` (Spalte `cms_funnels.economics`).

## Kontakte

Liste unter `#funnels/contacts` (alle) und `#funnels/<id>/contacts` (ein Funnel):
Filter alle, bestätigt, offen, Newsletter; je 50 Einträge; „Als CSV exportieren“
mit dem aktuellen Filter. Zu jedem Kontakt werden Hinweistext, Newsletter-Text und
die Zeitpunkte von Anforderung und Bestätigung gespeichert (Art. 7 Abs. 1 DSGVO).

Die Liste der Kontakte (alle oder je Funnel) zeigt Herkunft, „Weitergeklickt“, „Termin gebucht“, die
Zahl der Follow-up-E-Mails und „Abgemeldet“; der CSV-Export hat dafür eigene
Spalten.

## API

| Methode und Pfad | Zweck |
| --- | --- |
| `GET /api/v1/funnels?locale=de-DE` | Veröffentlichte Funnels und freie Downloads einer Sprache |
| `GET /api/v1/funnels/links/{token}` | Angaben zum Angebot hinter einem Link; `newsletterOnly`, dann `file: null`; `nextStep` |
| `POST /api/v1/funnels/links/{token}` | Datei laden, bestätigt die Adresse; bei `newsletterOnly` JSON `{"data":{"confirmed":true}}` |
| `POST /api/v1/funnels/{id}/views` | Aufruf des Formulars zählen; optional dieselbe Herkunft wie bei der Anfrage (`source`, `campaign`, `entryPath`, `hook`) und `step` (`welcome`, `thanks`); `204`; 120 je Netzadresse und Stunde |
| `POST /api/v1/funnels/{id}/requests` | Link anfordern: `email`, `consent: true` (nicht beim Newsletter-Tausch), `newsletter`, `requestId` (32 hex), `website` (Honeypot); `202` mit `sent` und ggf. `welcome`; `origin` optional: `source`, `campaign`, `entryPath`, `hook` (Kennung eines Aufhängers) |
| `POST /api/v1/funnels/{id}/welcome` | Klick auf das Angebot nach dem Eintragen zählen; Herkunft wie bei `views`; `204` |
| `POST /api/v1/funnels/links/{token}/next` | Klick auf den nächsten Schritt zählen; `counted` |
| `GET /api/v1/funnels/unsubscribe/{token}` | `title`, gekürzte `email`, `unsubscribed` |
| `POST /api/v1/funnels/unsubscribe/{token}` | abmelden |
| `GET /api/v1/admin/funnels?days=30` | alle Funnels: `days`, `periods`, `funnels[]` mit `id`, `name`, `version`, `published`, `locale`, `nodes[]` (`id`, `type`, `title`, `x`, `y`, `settings`, `fixed`), `edges[]` (`from`, `to`), `stats`, `booked`, `clicks` (je Link-Schritt), `hookStats` (`{Quelle: {Hook-Kennung: {views, requests, confirmations, nextSteps}}}`); dazu `newsletter` (`configured`, `fetchedAt`, `automations[]`, `mails[]`, `tags[]`, `service` mit `name`, `configured`, `tags`); je Funnel `followUp` (`sender` `vizyon`|`newsletter`, `tags[]`, `consent`); `days` ist 7, 30, 90 oder 365; je Funnel `pages[]` (`role`, `template`, `path`, `url`, `values`, `variants`, `missing`) und `roles`, dazu `templates`; Aufhänger im Schritt `optin` mit `channelText`, `temperature` und `url` (Landingpage bzw. Verkaufsseite samt `?h=`) |
| `GET /go/{funnel}/{link}` | Klick zählen und zum gespeicherten Ziel weiterleiten (`302`, `404 link_not_found`) |
| `POST /api/v1/admin/funnels/{id}?days=30` | Funnel speichern: `version`, `nodes[]`, `edges[]`, optional `followUp` (`sender`, `tags` optional; fehlt es, bleibt die Einstellung; Fehler unter `followUp.sender`, `followUp.tags`); Antwort `days` und `funnel`; `409 funnel_conflict` bei veralteter Version, `422 invalid_funnel` mit `fields` |
| `GET /api/v1/admin/funnels/settings` | Einstellungen aller Funnels (Formular, Datei), Sprachen, Mail-Status |
| `POST /api/v1/admin/funnels/{id}/pages/{role}` | Seite anlegen oder speichern: `version`, optional `template`, `path`, `values`, `variants`, `seoTitle`, `seoDescription`; JSON oder multipart (`payload`, `f0` …); Fehler `path`, `template`, `values.<Feld>`, `variants.<Aufhänger>.<Feld>` |
| `POST /api/v1/admin/funnels/{id}/pages/{role}/delete` | optionale Seite (`upsell`, `downsell`) entfernen, mit `version` |
| `GET /api/v1/admin/funnels/choices` | Titel, Sprache und Status für das Feld vom Format `download` (`managePosts` oder `manageWebsite`) |
| `POST /api/v1/admin/funnels/settings/{id}/delete` | Löschen mit `version` (CSRF) |
| `GET /api/v1/admin/funnels/contacts[/export]` | Kontakte bzw. CSV, Parameter `status`, `offset`, `funnel` (ID eines Funnels, sonst `422 invalid_funnel`) |
| `POST /api/v1/admin/funnels/contacts/{id}/delete` | Kontakt löschen (CSRF) |
| `POST /api/v1/admin/funnels/settings[/{id}]` | Anlegen oder speichern; JSON oder multipart mit `payload`, `file`, `preview` (CSRF); `previewAlt`, `removePreview`, `newsletterExchange`, `signUpByButton`, `reachTags`, `newsletterOnly` (nur beim Anlegen), `welcome` optional;  `nextStep` (`enabled`, `heading`, `text`, `label`, `url`), `series` (`enabled`, `stopOnBooking`, `mails[]` mit `day`, `email`) `hooks` (Liste wie oben, ohne `id` ist ein Aufhänger neu) und `hookRandom`; fehlt etwas davon, bleibt das Gespeicherte. |

Die Verwaltungsrouten (`/api/v1/admin/funnels…`) nehmen statt Sitzung und CSRF auch ein
[API-Token](API-TOKENS.md) (`Authorization: Bearer …`, nur über HTTPS) eines Administrators an.
Öffentliche Antworten tragen `Cache-Control: no-store` und `Referrer-Policy: no-referrer`.

Fehler der Felder kommen als `nextStep.<feld>`, `series.enabled`, `series.mails`
und `series.mails.<nr>.<feld>`, Aufhänger als `hooks`, `hooks.<nr>.<feld>`
(im Funnel `optin.hooks…`).

## Daten

- `cms_emails` (Migration `Version20270102090000`, übernimmt die bisherigen
  Texte): wiederverwendbare E-Mails. `series.mails[]` und Entwürfe speichern
  `{day, email}`.
- `cms_funnel_pages` (Migration `Version20270108090000`): je Funnel und Station `template`, `path`, `field_values`,
  `variants` (Abweichungen je Aufhänger, nur `optin`, `sales`, `apply`), `seoTitle`, `seoDescription`.
- `cms_funnels`: `nextStep`, `series`, `welcome` (JSON), `newsletterOnly`,
  `newsletterFollowUp`, `reachTags`.
- `cms_newsletter_reports`: Stand des letzten Abrufs (`automation`, `mail`, `tag`).
- `cms_funnel_setups`: je Funnel `layout` (ungenutzt), `sources`, `loose`, `links`, `reach` (JSON).
- `cms_funnel_contacts`: `source`, `campaign`, `entryPath`, `hook`, `originKey`,
  `nextStepAt`, `bookedAt`, `seriesStep`, `seriesNextAt`, `unsubscribedAt`, `consentRenewed`,
  `unsubscribeSeed`, `unsubscribeHash`.
- `cms_funnels` außerdem `hooks` (JSON) und `hookRandom`.
- `cms_funnel_days`: je Datei, Tag, Aufhänger (`hook`) und Quelle (`origin`) die Summen `views`,
  `requests`, `confirmations`, `nextSteps`, `bookings`, `mails`, `unsubscribes`, `welcomeClicks`.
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

- `tests/funnel-chaining.php` (in `test:funnels`) und `tests/funnel-chaining-ui.mjs`:
  „Danach“, Schutz vor Kreis und doppeltem Eintritt, Buttons zu Funnels,
  Übergänge, laufende E-Mails, Wertleiter, alter Hash.
- `tests/funnel-economics.php` (in `test:funnels`) und `tests/funnel-economics-ui.mjs`:
  Kosten, Schätzung, Urteil, Schnittstelle für echte Umsätze, Seitenfeld.

- `tests/funnel-pages.php`, `tests/emails.php`, `tests/email-migration.php`,
  `tests/emails-ui.mjs`: Seiten der Funnels, E-Mails und Übernahme.
- `composer test:funnel-signup` enthält `tests/funnel-signup.php`: nächster
  Schritt, Herkunft, Aufrufzähler, Aufhänger, Reihe mit Abmeldung und Ende
  nach Buchung, Ziel Termin, Zahlen je Schritt und ihre Rechnung; `tests/funnel-graph.php`
  (auch `composer test:funnels`): Schritte aus der Datei, Regeln, Speichern,
  unverbundene Schritte, Zahlen je Quelle, Löschen.
- `tests/funnel-hooks.php` (in `test:funnel-signup` und `test:funnels`): Adresse je
  Aufhänger, Rückfall, Verteilung, Zahlen je Aufhänger und Quelle, Obergrenze,
  Entfernen; `tests/hook-migration.php` (in `test:funnel-migration`): Übernahme
  der Variante B; `tests/funnel-hooks-ui.mjs`: Seitenfeld.
- `tests/newsletter-funnel.php` (in `test:funnel-signup` und `test:funnels`) und
  `tests/newsletter-funnel-ui.mjs`: Anmeldung ohne Datei und Angebot nach dem
  Eintragen.
- `tests/funnel-followup.php` (in `test:funnels`): Absender, Tags je Funnel und
  Tag-Abruf.
- `tests/funnel-variant-migration.php`: Abweichungen anderer Seiten entfernen.
- `tests/funnel-pages-migration.php`: Übernahme in `cms_funnel_pages`, Wiederholung, Rückbau.
- `composer test:funnel-migration`: Spalten, Tabelle, Wiederholung, Rückbau.
- `npm test`: `tests/funnel-signup-ui.mjs` (Baustein, Link- und Abmeldeseite),
  `tests/funnel-model.mjs` (Zahlen, Hinweise, Speicherform),
  `tests/funnel-stations-ui.mjs` (Stationen, Richtwerte), `tests/funnel-page-ui.mjs`
  (Bausteine und Speichern), `tests/funnel-page-values.mjs` (Vererbung), `tests/funnel-hooks-ui.mjs` (Varianten) und
  `tests/funnel-ui.mjs` (Liste, Pfad, „Versand“).

### Bilder und Videos in Vorlagen

Dateien laufen durch dieselbe Strecke wie bei [Blogbeiträgen](BLOG.md) (`SectionMedia`): gleiche Formate,
Grenzen (20 MB je Bild, 100 MB je Video, höchstens 20 Dateien, 100 MB und zwei neue Videos je Speichern),
Regeln unter `validation`, Alternativtexte, Bild-Editor und optionale Mobile-Variante. Optimiert wird vor dem
Datenbank-Commit; scheitert etwas (422, 409, Fehler beim Speichern), bleiben alte Werte und Dateien erhalten
und die neuen werden verworfen.

**Speicherweg:** Seiten werden einzeln gespeichert (`POST /api/v1/admin/funnels/{id}/pages/{role}`, mit `version`).
Mit Dateien ist der Body `multipart/form-data`: `payload` enthält das JSON, die Dateien heißen `f0`, `f1`, …; an
der Stelle des Bildes steht `{"upload": "f0", "alt": "…"}`. Gespeicherte Bilder bleiben als `{"mediaId": "…"}`.

**Besitz und Aufräumen:** `cms_funnel_media` hält je Funnel alle Medien seiner Seiten und Abweichungen. Ersetzen,
Entfernen und Löschen räumen nur weg, worauf nirgends mehr verwiesen wird (`MediaCleanup`).

**Website:**

```php
<?php $media = new \Vizyon\Feature\Content\Model\MediaValueResolver($page['media']); ?>
<?php if ($cover = $media->image($page['values']['cover'] ?? null)): ?>
<img src="<?= $escape($cover['src']) ?>" alt="<?= $escape($cover['alt']) ?>">
<?php endif; ?>
```

`tests/funnel-templates.php`, `tests/funnel-template-media.php` und `tests/funnel-page-values.mjs` prüfen die [Funnel-Vorlagen](#funnel-vorlagen).

## Verkaufs-Funnel

Verkaufsseite, Bestellung mit Zusatzangebot, Upsell, Downsell und Dankeseite mit Bezahlung: [SALES.md](SALES.md).
