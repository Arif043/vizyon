# High-Level-API für Fremdsysteme

Basis: `https://example.org/api/v1/integration` (gegebenenfalls mit `APP_BASE_PATH`).
Alle Endpunkte verlangen `Authorization: Bearer <API-TOKEN>`. Schreibende Anfragen
senden JSON mit `Content-Type: application/json`. Keine Session-Cookies, keine
CSRF-Tokens und kein Rückfall auf Browser-Anmeldungen. HTTPS ist verpflichtend,
außer bei echten lokalen Loopback-Anfragen.

Die API verwendet vorhandene CMS-Dienste und dieselben aktuellen Benutzerrechte.
Es gibt weder zusätzliche Token-Rollen noch eine zweite Datenhaltung.

## Endpunkte

| Methode | Pfad | Zweck |
| --- | --- | --- |
| GET | `/blogs?locale=de-DE` | Blog-Themen und konfigurierbare Felder ermitteln |
| GET | `/posts?pageKey=journal&q=Garten&locale=de-DE&offset=0` | Beiträge suchen/auflisten |
| POST | `/posts` | Beitrag erstellen und sofort sichtbar machen |
| POST | `/posts/{postId}/publish` | Kompatibilitätsendpunkt zum Anzeigen gespeicherter Beiträge |
| GET | `/posts/{postId}` | Beitrag anhand seiner ID lesen |
| GET | `/posts/{postId}/comments?status=pending&offset=0` | Kommentare lesen |
| POST | `/posts/{postId}/comments` | Kommentar erstellen |

`locale` ist bei Ermittlung, Liste und Erstellung optional; dann gilt die
Standardsprache der Website. Bei einer Beitrags-ID löst das CMS Seite und Sprache
automatisch auf. Antworten stehen unter `data`, Fehler unter `error`.
Authentifizierte Antworten sind mit `Cache-Control: no-store` geschützt.

## Beitrag erstellen

```http
POST /api/v1/integration/posts
Authorization: Bearer <API-TOKEN>
Content-Type: application/json
```

```json
{
  "pageKey": "journal",
  "body": "Mein neuer Beitrag."
}
```

Antwort: HTTP 201 mit `data.id`, `data.pageKey`, `data.locale`, Inhalt und
`data.status: "published"`. `schemaHash` und `version` werden intern aufgelöst,
nicht vom Fremdsystem übergeben. Die Erstellung macht den Beitrag sofort sichtbar.
Nichtleerer Editorinhalt und konfigurierte Pflichtfelder sind erforderlich.

Optional: `locale`, `bodyDelta` im vorhandenen Quill-Format und `elements` mit
zusätzlichen Werten gemäß Config. Es gibt keinen fest eingebauten Titelparameter:
Wenn die Config beispielsweise ein Textfeld `title` enthält, wird es über
`"elements": {"title": "Mein Titel"}` gesetzt. Nicht mitgesendete Elemente erhalten
ihre regulären Leer-/Container-Standardwerte. Definitions- und Medienprüfung
bleiben unverändert. Unbekannte Felder oder interne Versionswerte ergeben 422.
Uploads und Bearbeitung vorhandener Beiträge bleiben Teil der Verwaltungs-API.

Administrator und Redakteur dürfen erstellen und vollständige Beiträge lesen.
Moderatoren erhalten weiterhin nur die reduzierte Beitragsansicht und dürfen
keine Beiträge erstellen. `q` sucht im angezeigten Titel, maximal 200 Zeichen;
die Liste enthält `posts`, `total`, `offset` und `limit` (50).

Beitragserstellung ist nicht idempotent: Nach einem unklaren Netzwerkfehler zuerst
die Beitragsliste prüfen, statt den POST automatisch erneut auszuführen.

## Beitrag veröffentlichen

```http
POST /api/v1/integration/posts/{postId}/publish
Authorization: Bearer <API-TOKEN>
```

Kein Request-Body erforderlich; alternativ ein leeres JSON-Objekt senden. Die ID
stammt aus `data.id` der Erstellung oder der Beitragsliste. Seite, Sprache,
Config-Hash und aktuelle Version löst das CMS selbst auf. Angezeigt wird
der gespeicherte Inhalt, nicht zusätzlich mitgesendeter Inhalt. Bei neuen Beiträgen
ist dieser Aufruf nicht mehr nötig; deren Erstellung macht sie bereits sichtbar.

Antwort: HTTP 200 mit dem Beitrag unter `data`, einschließlich `status:
"published"`, `slug` und `publishedAt`. Administratoren und Redakteure dürfen
veröffentlichen; Moderatoren erhalten 403. Pflichtfelder, Medien, Inhalt und
URL-Konflikte werden wie im CMS geprüft. Ungültiger Inhalt ergibt 422;
zwischenzeitliche Änderungen können 409 ergeben. Es wird nicht automatisch
wiederholt. Bei einem unklaren Netzwerkfehler zuerst `GET /posts/{postId}` prüfen.

## Kommentar erstellen

```http
POST /api/v1/integration/posts/{postId}/comments
Authorization: Bearer <API-TOKEN>
Content-Type: application/json
```

```json
{
  "body": "Mein Kommentar.",
  "authorName": "Max Mustermann",
  "requestId": "0123456789abcdef0123456789abcdef"
}
```

Nur `body` ist erforderlich. Ohne `authorName` wird der vollständige Name des
Token-Benutzers verwendet. Ohne `requestId` erzeugt das CMS eine zufällige Kennung.
Die Antwort enthält `data.postId`, `data.requestId`, `data.submitted` und
`data.published`. Für sichere Wiederholungen eine eigene zufällige 32-stellige
Hex-Kennung mitsenden und bei einem Netzwerkfehler unverändert wiederverwenden;
andernfalls kann ein erneut gesendeter POST einen zweiten Kommentar erzeugen.

Alle drei aktiven Benutzergruppen können Kommentare einreichen und lesen.
Erstellung verlangt weiterhin einen veröffentlichten Beitrag mit aktivierten
Kommentaren. Ob direkt veröffentlicht oder auf Freigabe gewartet wird, entscheidet
die CMS-Einstellung des Beitrags – niemals der Token. Rate-Limits, Textvalidierung
und Regeln gegen doppelte Einreichungen bleiben erhalten.

Die authentifizierte Kommentarliste unterstützt `status=pending|approved|hidden`;
ohne Filter werden alle Status geliefert, auch bei inzwischen deaktivierter
Kommentarfunktion. Öffentliches Besucherformular und dessen CSRF-Schutz ändern
sich nicht. Die bisherige [Verwaltungs-API](EXTERNAL-BLOG-API.md) bleibt verfügbar.

## Prüfung

`composer test:external-blog-api` prüft beide API-Ebenen in isolierter SQLite-
Umgebung, einschließlich Rollen, Session-Ausschluss, automatischer Auflösung,
Validierung, Wiederholungen und Installation unter einem Unterpfad.
