# Website-Statistik

## Umfang und Definitionen

„Statistik“ lädt websiteweite Aggregate per Fetch, mit einem UTC-Zeitraum von
maximal 366 Tagen (Standard: letzte 30 Tage), Seitenübersicht und Tagesverlauf.
Nur Administratoren dürfen die Auswertung lesen. Die Inhaltssprache im
Header filtert diese bewusst nicht; Sprachvarianten sind getrennte Seitenpfade.

| Kennzahl | Berechnung |
| --- | --- |
| Seitenaufrufe | Ein Datensatz je Dokument und Besuch nach Zustimmung; Neuladen oder ein neuer Besuch nach Inaktivität zählt neu, Heartbeats nicht. |
| Besuche | Unterschiedliche zufällige Besuchskennungen im Zeitraum; tabbezogen, Ende nach 30 Minuten ohne Interaktion. Keine eindeutigen Personen. |
| Seiten je Besuch | Seitenaufrufe / Besuche. |
| Durchschnittliche Besuchsdauer | Gemessene aktive Sekunden / Besuche. |
| Durchschnittliche Zeit pro Seite | Gemessene aktive Sekunden / Seitenaufrufe. |
| Scrolltiefe | Mittelwert der maximal sichtbaren Dokumentanteile je Aufruf; kurze vollständig sichtbare Seiten ergeben 100 %. |

Zeit zählt nur im sichtbaren Tab und höchstens 60 Sekunden nach der letzten
Interaktion. Auch Ein-Seiten-Besuche können messbare Dauer haben. Werte sind
Näherungen: blockiertes JavaScript, fehlende Zustimmung, gesperrter Speicher,
Netzwerkfehler und Browser-Schließen verursachen Lücken. Ohne Session-Speicher
gilt eine Besuchskennung nur für das aktuelle Dokument. Neue Tabs sind keine
verlässliche Erkennung derselben Person; kopierter Tab-Speicher kann Kennungen teilen.

Auswertungen verwenden den UTC-Tag, an dem ein Aufruf begonnen hat. Seine
späteren Zeitaktualisierungen bleiben diesem Tag zugeordnet. Besuche über
Mitternacht zählen in der Gesamtübersicht einmal; tägliche Besuchszahlen dürfen
nicht zur Gesamtsumme addiert werden. Die Seitenliste ist auf 50 Pfade begrenzt,
die Gesamtwerte beziehen sich immer auf alle Seiten im Zeitraum.

## Website anbinden

Der Website-Controller stellt `$analytics` mit signiertem kanonischem Pfad,
Erfassungs-URL und Asset-Pfad bereit, ohne Session oder Routing-DB-Abfrage.
Im Website-Template einmal, beispielsweise im Footer:

```php
<?php require \Vizyon\Core\ApplicationFactory::directory()
    . '/templates/website/statistics.php'; ?>
```

Das Partial bindet CSS, das native JS-Modul und einen beschrifteten
Einwilligungsschalter ein. Die Beispielwebsite ist bereits angebunden.
Ohne Zustimmung werden weder Besuchskennungen angelegt noch Messdaten gesendet.
Die Zustimmung gilt im aktuellen Browser-Tab bis zum Widerruf oder Tab-Ende.
Do Not Track und Global Privacy Control verhindern die Erfassung.

Ein vorhandener Consent-Manager kann den Schalter steuern:

```js
window.dispatchEvent(new CustomEvent('vizyon:analytics-consent', { detail: true }));
// Widerruf:
window.dispatchEvent(new CustomEvent('vizyon:analytics-consent', { detail: false }));
```

Eine bereits erteilte Zustimmung kann vor dem Modulstart mit
`window.vizyonAnalyticsConsent = true` übergeben werden. Nicht pauschal setzen:
Der Betreiber muss die tatsächliche Zustimmung und seine Datenschutzhinweise
anbinden. Das ist eine technische Integration, keine Zusicherung rechtlicher
Konformität. Der Tracker ist für normale Dokumentnavigation vorgesehen; für
SPAs muss bei einem Seitenwechsel ein neuer serverseitig signierter Seitenkontext
bereitgestellt und ein neuer Tracker gestartet werden.

## Erfassung und Schutz

`POST /api/v1/statistics/collect` akzeptiert ausschließlich `token`, `viewId`,
`visitId`, `activeMs` und `scrollDepth` als JSON. Das signierte Token bindet den
Pfad für 24 Stunden; Query-Strings, Fragmente, CMS/API/Medienpfade, IP-Adressen,
Referrer und Browser-Fingerprints werden nicht gespeichert. Besuchskennungen
werden vor Speicherung installationsspezifisch mit HMAC abgeleitet. Diese
temporäre pseudonyme Kennung ist kein Nachweis vollständiger Anonymität.

Aktive Messwerte gehen etwa alle 15 Sekunden ein. Beim Verbergen/Verlassen nutzt
der Tracker [Visibility Events](https://developer.mozilla.org/en-US/docs/Web/API/Page_Visibility_API)
und [sendBeacon](https://developer.mozilla.org/en-US/docs/Web/API/Navigator/sendBeacon).
Beide können Anfragen verlieren; Navigation wird niemals blockiert. Kumulative
Maximalwerte verhindern Doppelerfassung bei Retries und vertauschter Reihenfolge.
Der Server begrenzt aktive Zeit zusätzlich auf die seit dem ersten Empfang
vergangene Zeit und maximal 24 Stunden pro Aufruf.

Der Collector setzt keine Cookies. Fremde Origins, ungültige Signaturen und
unerwartete Felder werden abgewiesen. Ein separater atomarer Grenzwert erlaubt
120 Anfragen pro Minute/IP; private Dateinamen verwenden täglich wechselnde,
HMAC-abgeleitete Schlüssel. Das begrenzt Missbrauch, beweist aber keine echten
Besucher: signierte öffentliche Seiten können auch von Bots geladen werden.
Reverse-Proxys müssen Schema und Clientadresse vertrauenswürdig bereitstellen.

`GET /api/v1/admin/statistics?from=YYYY-MM-DD&to=YYYY-MM-DD` benötigt eine aktive
CMS-Sitzung oder ein [API-Token](API-TOKENS.md) (`Authorization: Bearer …`, nur über HTTPS) eines Administrators
und liefert nur Aggregate, niemals Besucherkennungen.

## Betrieb und Tests

Migration `Version20261024090000` erstellt ausschließlich `cms_statistics_views`.
Vorher sichern, dann `composer migrate -- --no-interaction`; im Website-Projekt
anschließend `composer assets`. Private Schlüssel und Limiter liegen unter
`var/statistics/` und gehören nicht ins DocumentRoot oder ins Repository.
Der Schlüssel muss über Deployments erhalten bleiben; Rotieren macht offene
Seitentokens ungültig. Seiten mit Tokens nicht länger als 24 Stunden cachen.

Messdaten werden nicht automatisch gelöscht. Betreiber müssen eine passende
Aufbewahrungsfrist und Löschroutine festlegen; Datenbank-Backups sind entsprechend
zu behandeln. Die Tabelle speichert einen Datensatz pro erfasstem Seitenaufruf,
nicht pro Heartbeat; Reports verwenden indizierte Doctrine-Aggregate.

Tests: `composer test:statistics`, `composer test:statistics-migration`,
`node --test tests/statistics-ui.mjs`. Temporäre SQLite-Daten und Mock-Transporte
prüfen Formeln, UTC-Ränder, Wiederholungen, Signaturen, Rechte, Einwilligung,
Widerruf, Inaktivität und alle vier UI-Zustände.
