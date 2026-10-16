# Frontend-Anbindung und Inhaltswerte

## Status und Verantwortung

Die implementierte serverseitige Anbindung läuft über `Vizyon\Api\CmsReader`.
Website-Code greift niemals direkt auf Doctrine oder die Datenbank zu. Vertrag,
Preview-Abgrenzung und Read-only-Verbindungen: [CMS-READ-API.md](CMS-READ-API.md).

Das Website-Frontend liest freigegebene Werte und rendert eigene Komponenten.
Es adressiert Inhalte über dieselben technischen Schlüssel und dasselbe Nesting
wie die Config; Labels sind nur CMS-Anzeigenamen. Website-Pfade benötigen einen
passenden Frontend-Router, nicht einen vom CMS generierten HTML-Baukasten.

Auth ist in [AUTH.md](AUTH.md) implementiert, Standardtitel/Favicon/Medien in
[GENERAL-MEDIA.md](GENERAL-MEDIA.md), allgemeines SEO in
[GENERAL-SEO.md](GENERAL-SEO.md). `GET /api/v1/general` liefert aktuell
`defaultTitle`, `favicon`, `seo`, `headTags`, `headLinks`, `socialProfiles`, `presentation` und
`routing` (aktive Sprachen und automatische Präfixregel; siehe [MULTILINGUAL.md](MULTILINGUAL.md)).
Dieses Feld beschreibt gespeicherte CMS-Einstellungen, nicht zwingend die aktive
Website-Veröffentlichung. Das Frontend verwendet die lokale Routingdatei bzw.
`$routingSettings`; siehe [ROUTING-SNAPSHOT.md](ROUTING-SNAPSHOT.md).
Alle folgenden dynamischen
Inhaltsrouten und Erweiterungen sind Zielverträge, noch keine laufenden APIs.

## Vorgeschlagene Lese-API

| Route | Ergebnis |
| --- | --- |
| `GET /api/v1/general` | Feste Website-Basis plus zusätzliche Werte unter `data.elements` |
| `GET /api/v1/pages/{pageKey}` | Veröffentlichte Seite mit title, seo und sections |
| `GET /api/v1/pages/{pageKey}/posts` | Veröffentlichte Beiträge genau dieser freigegebenen Seite |
| `GET /api/v1/pages/{pageKey}/posts/{postId}` | Veröffentlichter Beitrag mit passender Seitenzuordnung |
| `GET /api/v1/posts/{postId}/comments` | Freigegebene Kommentare, falls für die Seite aktiviert |
| `POST /api/v1/posts/{postId}/comments` | Kommentarannahme; Gastmodus/Rechte noch offen |

`pageKey` ist der Config-Schlüssel, nicht Label, Website-Pfad oder Listenindex.
Einzelabfragen liefern `data` als Objekt; paginierte Listen `data` als Array und
`meta` mit page/perPage/total. Vorschau und Entwürfe benötigen geschützte Routen.
Die Veröffentlichung dynamischer Werte bleibt ein eigener Umsetzungsschritt.
Die allgemeine Basis-API ist bereits öffentlich; Zugriff auf zukünftige
Inhaltsrouten und Origin-Freigaben wird vor Implementierung festgelegt.

Für allgemeine Werte entspricht beispielsweise `data.elements.contact` dem
Config-Container `general.contact`. Die festen `seo`-/`headTags`-Felder und
`POST /api/v1/admin/general/seo` bleiben unabhängig von diesen Elementen bestehen.
Allgemeines SEO wird nicht in Config-Container überführt.
Die implementierten festen Erweiterungen `socialProfiles` und `presentation` stehen
ebenfalls außerhalb von `data.elements`; Vertrag und Status siehe
[GENERAL-PREFERENCES.md](GENERAL-PREFERENCES.md).

## Rekursives Werteformat

Eine Seite liefert `pageKey`, `path`, `schemaRevision`, `version`, `title`,
`seo` und `sections`. Der Titel ist der aufgelöste Seitentitel/Standardtitel.
`seo` enthält die lokale Einzelcontainer-Instanz oder `null`, falls keine
Definition existiert; die SEO-Vererbung erfolgt im Frontend-Adapter. Abschnitte
sind Maps unter ihrem Config-Schlüssel; jeder enthält `elements`.

- Skalare sind Strings/Zahlen oder bei fehlendem optionalem Wert `null`.
- Bilder sind `{mediaId, alt}`, Videos `{mediaId}`; nur `ready`-Medien.
- Links sind `{url, label}`; Ausgabe escapen und URL-Schemata prüfen.
- Bilderserien sind geordnete Listen `{id, mediaId, alt}`.
- Einzelcontainer sind `{id, elements}`.
- Wiederholbare Container sind geordnete Listen solcher Instanzen, leer `[]`.
- Jeder konfigurierte Schlüssel erscheint auch bei fehlendem Wert;
  ein unbekannter Schlüssel wird nicht stillschweigend akzeptiert.

Die API kann beim Implementieren aufgelöste Medien-URLs ergänzen; `mediaId`
bleibt die Referenz. IDs sind opak und serverseitig erzeugt. Das genaue
ID-Verfahren bleibt offen. Reihenfolge ergibt sich aus Listenposition,
Identität ausschließlich aus ID. Neue Fassungen eines Containers behalten
seine logische Instanz-ID. Config-/Systemdaten werden nicht in `elements` gemischt.

[greenpanorama.values.json](examples/greenpanorama.values.json) zeigt eine
Beispielseite mit zwei Leistungen und verschachtelten Stichpunkten. Die IDs
und Medienreferenzen sind erfunden, keine existierenden Dateien. Drei der
fünf Startinstanzen wurden in diesem Beispiel redaktionell entfernt; die
Config erlaubt das. Nur die Seite „Leistungen“ wird gezeigt, nicht die ganze Website.

## Instanzadressierung und Schreibaktionen

Die folgenden geschützten POST-Routen sind Vorschläge:

| Route | Aktion |
| --- | --- |
| `/api/v1/admin/content/values` | Einen definierten Wert ändern |
| `/api/v1/admin/content/instances` | Instanz eines wiederholbaren Containers hinzufügen |
| `/api/v1/admin/content/instances/reorder` | Bestehende Instanzen einer Sammlung umsortieren |
| `/api/v1/admin/content/instances/{id}/delete` | Instanz samt Unterinstanzen entfernen |

Jede Mutation erhält `definitionPath`, `parentIds`, `expectedVersion` und
`schemaRevision`. `definitionPath` nutzt technische Config-Schlüssel;
`parentIds` enthält von außen nach innen alle übergeordneten Container-IDs,
auch Einzelcontainer. Der Server löst selbst Seite/Abschnitt und Besitz auf;
der Pfad ist weder ein Dateizugriff noch ein frei ausführbarer JSON-Ausdruck.
IDs anderer Seiten/Eltern werden abgewiesen.

Beispiel: Hinweis einer konkreten Leistung ändern:

```json
{
  "definitionPath": "content.services.sections.offer.elements.services.elements.details.elements.notice",
  "parentIds": ["service-01", "details-01"],
  "expectedVersion": 3,
  "schemaRevision": "2026-10-08.config-v1",
  "value": "Besichtigung nach Terminvereinbarung."
}
```

Hinzufügen erhält `elements`, vergibt eine neue ID und hängt die Instanz an.
Pflichtwerte dürfen bei Entwürfen fehlen; Typfehler sind immer verboten.
Sortieren erhält `orderedIds`: exakt dieselben aktuellen IDs, ohne Duplikate,
Auslassungen oder fremde Instanzen. Der Definitionspfad adressiert die Sammlung,
`parentIds` deren Eltern, nicht die zu sortierenden Kindinstanzen.
Löschen adressiert Sammlung/Eltern plus Ziel-ID in der Route.

Der Server prüft Config-Freigaben, Benutzerrechte, Anzahlgrenzen, Typen und
Versionskonflikte. Jede Mutation aktualisiert ihre gesamte Inhaltsfassung
transaktional und gibt die neue Version zurück. Struktur- und Versionswechsel
dürfen während eines Schreibens nicht unbemerkt passieren. Leere `parentIds`
sind nur bei Elementen außerhalb eines Containers erlaubt.

## Fehler und Medienkonsistenz

Fehler verwenden `error.code`, `error.message`, bei dynamischen Feldfehlern
zusätzlich `error.fields` mit Definitionspfad und Instanzkontext. Dieses
kontextbezogene Feldfehlerformat ist geplant. Die implementierten festen
Einstellungen liefern bereits `error.fields` mit Formularschlüsseln wie
`timezone` oder `profiles.0.url`, ohne dynamischen Instanzkontext.

- `400`: Anfrageformat; `422`: Typ-, Werte- oder Anzahlfehler.
- `401`/`403`: Anmeldung/Rechte; UI-Ausblenden ersetzt keine Serverprüfung.
- `404`: Inhalt nicht verfügbar; öffentliche Antworten verraten keine Entwürfe.
- `409`: veraltete Version/Revision oder konkurrierende Instanzänderung.
- `429`: Rate Limit; `500`: verständliche Meldung ohne interne Details.

Medienoptimierung läuft vor Inhaltsänderungen; queued/processing/failed sind
keine veröffentlichbaren Referenzen. Nach Commit werden freigegebene alte
Medien nur dann vollständig bereinigt, wenn keine relevante Fassung sie noch
referenziert. Entfernen einer Elterninstanz umfasst ihre Unterinstanzen, prüft
aber gemeinsame Medienreferenzen. Dateibereinigung hat wiederholbare Jobs.

## Sicherheit und Darstellung

Aktive Config-Definitionen und administrative Rechte werden nicht ungeprüft
öffentlich ausgeliefert. Cookiebasierte Schreiboperationen benötigen CSRF.
Konfigurierte Texte sind Klartext; der Beitragseditor ist ein eigenes Modul.
Frontend-Komponenten escapen Werte und bilden Laden/Fehler/Leer/Erfolg ab.
Caches für veröffentlichte dynamische Inhalte werden bei Änderungen invalidiert;
Entwürfe, Vorschau und Administration sind `no-store`.
Unbekannte Frontend-Zuordnungen benötigen einen kontrollierten Fallback;
Komponenten und Config werden vor Aktivierung gemeinsam geprüft.
