# Allgemein – Profile, Sprache und Darstellung

Sprachänderungen veröffentlichen zusätzlich eine lokale Routingdatei für das
Frontend. Beim Öffnen des angemeldeten Dashboards wird sie automatisch angelegt,
mit Config-Pfaden abgeglichen und bei Bedarf repariert. Inhalt und Darstellungswerte
bleiben in der DB; siehe [ROUTING-SNAPSHOT.md](ROUTING-SNAPSHOT.md).

## Status und Abgrenzung

Diese Bereiche sind implementierte CMS-Funktionen unter „Allgemein“.
Wie Standardtitel, Favicon und allgemeines SEO besitzen sie feste Felder und
Validierung außerhalb der Config. Die Werte sind editierbar und werden über
Doctrine gespeichert. `general.social_profiles` und `general.presentation`
sind für diese Systemfunktionen reserviert.

## Social-Media-Profile

Unter **Allgemein → Social-Media-Profile** wird eine geordnete Liste gepflegt.
Jeder Eintrag enthält einen Anzeigenamen und eine vollständige HTTPS-Profil-URL,
beispielsweise Instagram, LinkedIn oder YouTube. Weitere Plattformen benötigen
keine Config-Änderung. Einträge lassen sich hinzufügen, ändern, entfernen und
mit tastaturbedienbaren Aktionen umsortieren; ihre IDs bleiben dabei stabil.
Zuerst wird die URL eingegeben: Bekannte Plattformen (Instagram, LinkedIn,
YouTube, TikTok, X …, auch Subdomains) schlagen den Anzeigenamen vor, solange
kein eigener Name eingetragen ist. Jede Zeile zeigt Name und Domain im Kopf.

Jedes Profil hat die Checkbox **Auf der Website anzeigen** (`visible`, Standard
`true`). Ausgeblendete Profile bleiben gespeichert und im Dialog bearbeitbar,
tragen dort den Hinweis „Ausgeblendet“ und fehlen in allen öffentlichen Ausgaben:
`GET /api/v1/general`, `CmsReader::general()`, `$general['socialProfiles']` in
Website-Templates sowie `sameAs` im strukturierten SEO. Öffentlich bleibt die
Form `id`, `label`, `url` unverändert; Websites müssen nichts filtern.

Leere Listen sind zulässig. Anzeigenamen sind Pflichtfelder; URLs mit
Zugangsdaten, Steuerzeichen oder anderen Protokollen werden abgewiesen.
Das CMS führt keine URL-Abrufe aus. Das Frontend entscheidet über die Darstellung
der Links und escaped Namen/URLs. Diese Werte erzeugen keine SEO- oder
Open-Graph-Tags; plattformspezifische Kontofelder gibt es im SEO-Dialog nicht.
Maximal 20 Profile, Namen mit 1–100 Unicode-Zeichen und URLs bis 2048 Zeichen.
Nicht-ASCII-Domains müssen als Punycode-URL angegeben werden.

## Sprache und Darstellung

Unter **Allgemein → Sprache und Darstellung** gibt es feste Auswahlfelder:

| Feld | Bedeutung | Beispiel |
| --- | --- | --- |
| Unterstützte Sprachen | Checkbox je aktiver Website-Sprache | Deutsch und Englisch |
| Standardsprache | Eine der aktivierten Sprachen | `de-DE` |
| Zeitzone | IANA-Zeitzone für die Anzeige von Zeitpunkten | `Europe/Berlin` |
| Datumsformat | Auswahl aus zentralen Formatvorgaben | `09.10.2026` oder `2026-10-09` |
| Uhrzeitformat | 24- oder 12-Stunden-Anzeige | `14:30` oder `2:30 PM` |

Es werden keine Startwerte gespeichert: leere Auswahlen ergeben `null`.
Die Sprachliste ist initial leer. Eine Sprache erzeugt URLs ohne Präfix,
mehrere mit Präfix; siehe [MULTILINGUAL.md](MULTILINGUAL.md).
Unterstützte Sprachen: de-DE, de-AT, de-CH, en-GB, en-US, fr-FR, es-ES,
it-IT, nl-NL, pt-PT, pl-PL und tr-TR. Zeitzonen stammen aus PHPs IANA-Liste.
Datumskennungen: `day_month_year`, `iso`, `month_day_year`; Uhrzeit: `24h`, `12h`.
Keine frei ausführbaren Format-Ausdrücke; die API überträgt stabile Kennungen,
nicht PHP-spezifische Formatstrings.

Das CMS speichert Zeitpunkte in UTC; erst die Anzeige rechnet um. Website-Templates
erhalten dafür `$dates` (`Vizyon\Api\Dates`), das Zeitzone, Datums- und Uhrzeitformat
anwendet:

```php
<time datetime="<?= $escape($dates->iso($item['publishedAt']) ?? '') ?>"><?= $escape($dates->date($item['publishedAt']) ?? '') ?></time>
```

`date()`, `time()`, `dateTime()` und `iso()` (für `datetime`-Attribute, mit lokalem Offset)
nehmen ISO-Zeitpunkte oder `DateTimeInterface`; leere oder unlesbare Werte ergeben `null`.
Reine Kalenderdaten (`2026-10-09`, z. B. aus `Content::date()`) werden nur formatiert,
nie zwischen Zeitzonen verschoben. Nicht festgelegte Werte fallen auf UTC, ISO-Datum und
24 Stunden zurück. Eigene Einbettungen bauen den Formatierer mit
`Dates::fromPresentation($cms->general()['presentation'])`.
Die Standardsprache steuert die Website-Ausgabe und deren `lang`-Attribut;
sie erzeugt weder Übersetzungen noch mehrsprachige Inhalte und ändert nicht
automatisch die Sprache der CMS-Oberfläche.

## Bedienung und Speicherung

Beide Bereiche erscheinen wie SEO als kompakte Zeilen unter Allgemein. Details
werden erst beim Öffnen des jeweiligen nativen Dialogs geladen. Schließen erhält
Entwürfe; während des Speicherns sind Schließen und Escape gesperrt. Mobil sind
die Dialoge vollflächig, ab Tablet zentriert und bei Bedarf scrollbar. Nur
Administratoren dürfen speichern; andere Gruppen sehen sie schreibgeschützt.
Native Fetch-Aufrufe benötigen Session, CSRF-Schutz und serverseitige Validierung.
Jedes Formular behandelt Laden, Fehler mit Wiederholung, leere Werte und Erfolg.
Fehler erhalten Eingaben; Speichern ersetzt ausschließlich den jeweiligen Bereich.

Die öffentliche allgemeine Lese-API liefert die festen Felder `socialProfiles`
und `presentation` zusätzlich ausliefern, nicht unter `data.elements`.
Das angebundene Frontend muss die Vorgaben ausdrücklich übernehmen.
Bestehende Titel-, Favicon- und SEO-Werte bleiben unberührt.

## API, Migration und Tests

- `GET /api/v1/general/presentation-options`: erlaubte Auswahlwerte und Labels.
- `POST /api/v1/admin/general/social-profiles`: `{ "profiles": [...] }`;
  jeder Eintrag hat `id`, `label`, `url` und optional `visible` (Boolean, fehlt =
  `true`). Neue Einträge senden `id: null` oder lassen die ID weg. Der Server erzeugt
  IDs; Listenposition ist die Reihenfolge. Die Antwort enthält alle Profile mit `visible`.
- `GET /api/v1/admin/general/social-profiles`: angemeldete Benutzer; wie
  `GET /api/v1/general`, aber mit ausgeblendeten Profilen und `visible`.
- `POST /api/v1/admin/general/presentation`: vollständiges Objekt mit
  `language`, `languages`, `timezone`, `dateFormat`, `timeFormat`;
  `languages` ist eine Liste von Sprachkennungen, `language` ihre Standardsprache.
  `""` setzt skalare Felder zurück; leere Sprachliste verlangt leere Standardsprache.
  Alte Einzelsprachen-Payloads bleiben bei einsprachigen Websites kompatibel.

Beide Schreibrouten benötigen Administratorrechte und `X-CSRF-Token`.
Validierungsfehler (`422`) enthalten `error.fields` für zugängliche Feldhinweise.
Unbekannte/gelöschte Profil-IDs ergeben `409` mit einer expliziten Neu-Laden-Aktion;
einzelne Formulare bleiben ansonsten vollständige Ersetzungen ohne Versionsvergleich.

`composer migrate` ergänzt nullable JSON-Spalten `social_profiles` und
`presentation` (`Version20261009120000`), ohne bestehende Werte zu verändern.
`composer test:general-preferences` prüft ORM-Persistenz, Validierung, Rechte,
CSRF und getrennte Updates. `node --test tests/preferences-ui.mjs` prüft
AJAX-Zustände, Entwurferhalt, Wiederholung und Feldfehler.
