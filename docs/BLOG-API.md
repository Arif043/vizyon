# Blog-API für Dashboard und externe Clients

Die geschützten Blog-Endpunkte liegen unter `/api/v1`, gegebenenfalls mit
`APP_BASE_PATH` davor. Das Dashboard sendet das Sitzungscookie und bei
Schreibanfragen `X-CSRF-Token`. Externe Clients senden
`Authorization: Bearer <API-TOKEN>` über HTTPS. Beide verwenden dieselben
Payloads, Antworten und Benutzerrechte. API-Tokens öffnen keine PHP-Sitzung.

## Endpunkte

| Methode und Pfad | Verhalten |
| --- | --- |
| `GET /blogs` | Konfigurierte Blogs suchen. Antwort mit `locale`, `blogs[]`, Seitenschlüsseln und Felddefinitionen |
| `GET /blogs/overview` | Sammelansicht: je Blog Seite, Pfad, `total`, `published`, `updatedAt`, `pendingComments` (nur mit Moderationsrecht, sonst `null`) und die 8 zuletzt geänderten Beiträge (`recent[]`, ohne Text) |
| `GET /posts?pageKey=journal` | Beiträge auflisten. Optional `q` für Titelsuche und `offset` für die Seitennummerierung in Schritten von 50. Je Beitrag `pendingComments`: wartende Kommentare (nur mit Moderationsrecht, sonst `null`) |
| `POST /posts?pageKey=journal` | Beitrag anlegen. Antwort HTTP 201 |
| `GET /posts/{id}` | Beitrag lesen |
| `POST /posts/{id}` | Beitrag mit `version` und `schemaHash` aktualisieren |
| `POST /posts/{id}/publish` | Gespeicherten Beitrag anzeigen |
| `POST /posts/{id}/unpublish` | Beitrag ausblenden |
| `POST /posts/{id}/delete` | Beitrag mit `version` und `schemaHash` löschen |
| `GET /posts/{id}/comments` | Moderationsliste. Optional `status=pending\|approved\|hidden` und `offset` |
| `POST /posts/{id}/comments` | Kommentar nach der gespeicherten Moderationsregel einreichen |
| `POST /posts/{id}/comments/settings` | Kommentarannahme für den Beitrag ändern |
| `POST /posts/{id}/comments/{commentId}/{action}` | Kommentar mit `approve`, `hide` oder `delete` moderieren |

Sammlungsanfragen können `locale=de-DE` übergeben. Ohne Angabe verwendet
der Server die Standardsprache der Website. Bei einer Beitrags-ID ermittelt
der Server Seite und Inhaltssprache aus dem Beitrag. Optionale Angaben
`pageKey` und `locale` müssen zur gespeicherten Zuordnung passen.

## Beiträge speichern

```http
POST /api/v1/posts?pageKey=journal&locale=de-DE
Authorization: Bearer <API-TOKEN>
Content-Type: application/json
```

```json
{"body": "Mein neuer Beitrag."}
```

Alternativ zum Klartext kann `bodyDelta` ein Quill-Delta enthalten (Formate:
[BLOG.md](BLOG.md), auch Code im Text und Codeblöcke). Zusätzliche
Werte wie Titel folgen der CMS-Konfiguration und stehen unter `elements`.
Bei einer Neuanlage ohne `version` und `schemaHash` liest der Server die
aktuelle Konfiguration und ergänzt fehlende Standardwerte. Das Dashboard
sendet beide Werte, damit eine zwischenzeitliche Config-Änderung erkannt wird.
Bei Aktualisierungen und Löschungen sind beide Werte Pflicht. Ein Konflikt
liefert HTTP 409. Speichern macht Beiträge direkt auf der Website sichtbar.

Beiträge mit Dateien werden an dieselben Endpunkte als `multipart/form-data`
gesendet. `payload` enthält dieselben JSON-Felder. Dateien werden als `f0` bis
`f19` übertragen und im passenden Element etwa mit `{"upload":"f0"}` referenziert.
Bilder im Beitragstext sind Delta-Blöcke `{"insert":{"figure":{"upload":"f1","caption":"…","alt":"","size":"text"}}}`
(`size`: `text` oder `wide`); gespeicherte Bilder stehen dort mit `mediaId`.
Format und Grenzen beschreibt [BLOG.md](BLOG.md#bilder-im-beitragstext).
Anzeigen und Ausblenden akzeptieren ein leeres Objekt oder das vollständige
Paar aus `version` und `schemaHash`.

Die gemeinsame Antwort enthält `data.key`, `data.locale`, `data.schemaHash`
und `data.post`. Der Beitrag enthält unter anderem `id`, `version`, `status`,
`slug`, `elements` und `media`. Moderatoren erhalten nur die für ihre Rolle
erlaubten Beitragsdaten. Listen enthalten unter `data.posts` nur Kurzfassungen.
Fehler enthalten `error.code`, `error.message` und gegebenenfalls `error.fields`.

## Kommentare

Beim Einreichen genügt `{"body":"Mein Kommentar."}`. Optional sind
`authorName` und eine 32-stellige Hex-`requestId`. Der Server ergänzt fehlende
Werte und gibt die verwendete `requestId` sowie `submitted` und `published` zurück.
Für wiederholbare Anfragen nach Netzwerkfehlern dieselbe selbst erzeugte ID
mitschicken. Die Freigabe folgt der Einstellung des Beitrags.
Versionsfelder für Moderation und Einstellungen beschreibt [COMMENTS.md](COMMENTS.md).

Öffentliche Gastkommentare behalten ihre separaten Besucher-Endpunkte mit
öffentlicher Ausgabe und eigenem CSRF-Abruf.

## Wechsel von Vizyon 2.4

Die bisherigen Blogpfade unter `/api/v1/integration/*` und
`/api/v1/admin/content/{key}/blog*` entfallen. Clients verwenden die obigen
Pfade und lesen Beitragsdetails einheitlich aus `data.post`. Bei der Neuanlage
stehen `pageKey` und `locale` in der URL. Core und veröffentlichte Dashboard-Assets
gemeinsam ausrollen. Die Umstellung benötigt keine Datenbankmigration.
