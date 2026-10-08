# Frontend-Anbindung

## Verantwortung und Status

Das Frontend verbindet sich mit dem CMS, liest freigegebene Inhalte und ordnet
deren Typ- und Elementschlüssel eigenen Darstellungskomponenten zu. Die
generierte CMS-Oberfläche dient der Redaktion.

Eine versionierte JSON-REST-API unter `/api/v1` ist der Ausgangsvorschlag.
Auth-Endpunkte sind bereits implementiert und in [AUTH.md](AUTH.md) beschrieben.
Website-Standardtitel, Favicon und Medien-Endpunkte sind in
[GENERAL-MEDIA.md](GENERAL-MEDIA.md) dokumentiert; `GET /api/v1/general` ist implementiert.
Die folgenden Inhaltsrouten und Payloads sind weiterhin Vorschläge.

## Vorgeschlagene Schnittstellen

| Zugriff | Route | Zweck |
| --- | --- | --- |
| Lesen | `GET /api/v1/general` | Freigegebene allgemeine Website-Werte |
| Lesen | `GET /api/v1/pages/{slug}` | Veröffentlichte Seite |
| Lesen | `GET /api/v1/pages/{slug}/posts` | Veröffentlichte Beiträge zum Thema dieser Seite |
| Lesen | `GET /api/v1/posts` | Veröffentlichte Beiträge, paginiert |
| Lesen | `GET /api/v1/posts/{slug}` | Veröffentlichter Beitrag |
| Lesen | `GET /api/v1/posts/{id}/comments` | Freigegebene Kommentare |
| Schreiben | `POST /api/v1/posts/{id}/comments` | Kommentar einreichen; Berechtigung und Gastmodus noch offen |
| Lesen | `GET /api/v1/glossary` | Veröffentlichte Begriffe |
| Lesen | `GET /api/v1/faqs` | Veröffentlichte Fragen und Antworten |
| Redaktion | `/api/v1/admin/...` | Geschützte Inhaltspflege, Benutzer/Gruppen und Statistik |

„Lesen“ beschreibt den Zugriffstyp; ob die Lese-API ohne Anmeldung verfügbar
ist, bleibt offen. Vorschau ist ein eigener geschützter Zugriff. Interne
Strukturdefinitionen und Berechtigungsdaten werden nicht öffentlich ausgeliefert.

## Beispiel einer Inhaltsantwort

```json
{
  "data": {
    "id": "page_123",
    "pageKey": "home",
    "slug": "startseite",
    "schemaRevision": "2026-10-08.1",
    "version": 3,
    "title": "Startseite",
    "seo": { "title": "Startseite", "description": "Willkommen bei Vizyon." },
    "sections": [
      {
        "sectionKey": "home_hero",
        "elements": { "headline": "Willkommen", "intro": "Neuigkeiten aus Vizyon." }
      }
    ]
  }
}
```

`pageKey` und `sectionKey` referenzieren die Konfiguration. `elements` enthält
die gespeicherten Werte unter ihren definierten Schlüsseln. `seo` enthält im
Vorschlag die aufgelösten allgemeinen und seitenspezifischen Werte.
IDs sind opake stabile Zeichenfolgen; ein konkretes ID-Verfahren ist noch offen.
`schemaRevision` bezeichnet die Definition, gegen die diese Fassung validiert
wurde. Die Aktivierung inkompatibler Strukturen muss auch veröffentlichte
Fassungen und deren Frontend-Komponenten berücksichtigen.

## Listen, Fehler und Konflikte

Listen liefern `data` als Array und `meta` mit `page`, `perPage` und `total`.
Filter und Sortierfelder werden explizit erlaubt; Seitengrößen sind begrenzt.
Zeitstempel verwenden ISO 8601 mit Zeitzone.

Fehler besitzen `error.code`, `error.message` und bei Feldfehlern
`error.fields` mit Feldpfad und Meldung. Vorgesehene HTTP-Statuscodes:

- `400`: ungültiges Anfrageformat; `422`: ungültige Feldwerte.
- `401`: fehlende oder ungültige Anmeldung; `403`: unzureichende Rechte.
- `404`: Inhalt nicht verfügbar; öffentliche Zugriffe verraten keine Entwürfe.
- `409`: veraltete Inhaltsversion oder Konflikt mit der aktiven Struktur.
- `429`: zu viele Anfragen; `500`: interner Fehler ohne technische Details.

Redaktionelle Änderungen übergeben die erwartete Versionsnummer. Der Server
weist veraltete Änderungen ab, statt sie stillschweigend zu überschreiben.

## Integration und Datenschutz

Das Frontend behandelt Laden, Fehler mit Wiederholung, leere Ergebnisse und
Erfolg ausdrücklich. Unbekannte Elementtypen erhalten einen kontrollierten
Fallback; Frontend und Konfiguration werden vor Aktivierung gemeinsam geprüft.

Öffentliche Antworten enthalten keine Benutzer-E-Mails oder sonstigen internen
Personendaten. Statistikzugriff bleibt geschützt. Erfassung von Nutzungsdaten
ist erst nach Festlegung von Zweck, Datenumfang und Aufbewahrung Bestandteil
der Implementierung.

Cache-Einträge werden bei Veröffentlichung und Zurückziehen invalidiert.
Entwürfe und Vorschauantworten dürfen nicht in öffentliche Caches gelangen.
Bei getrennten Origins wird CORS gezielt konfiguriert; administrative
Geheimnisse gehören nicht in den Browser des öffentlichen Frontends.
