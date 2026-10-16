# Blog-API für Fremdsysteme

Für einfache Integrationen gibt es jetzt die [High-Level-API](INTEGRATION-API.md)
ohne manuelle `schemaHash`-/Versionsangaben. Diese Seite beschreibt die weiterhin
kompatiblen Verwaltungsendpunkte des CMS.

Integrationen verwenden dieselben Verwaltungsendpunkte wie das CMS. Jede Anfrage
sendet `Authorization: Bearer <API-TOKEN>` über HTTPS. Session-Cookies und CSRF-
Tokens sind dabei nicht erforderlich. Rechte, Sperrung, Ablauf und Widerruf des
Token-Benutzers gelten unverändert. Tokens ausschließlich serverseitig speichern.

## Endpunkte

Alle Pfade beginnen mit `/api/v1/admin`; ein vorhandener `APP_BASE_PATH` kommt davor.

| Aktion | Methode und Pfad |
| --- | --- |
| Seiten/Blog-Themen finden | `GET /content` |
| Beiträge suchen/auflisten | `GET /content/{pageKey}/blog?locale=de-DE&q=Garten&offset=0` |
| Beitrag lesen | `GET /content/{pageKey}/blog/{postId}?locale=de-DE` |
| Beitragsentwurf erstellen | `POST /content/{pageKey}/blog?locale=de-DE` |
| Kommentar erstellen | `POST /content/{pageKey}/blog/{postId}/comments?locale=de-DE` |
| Kommentare lesen | `GET /content/{pageKey}/blog/{postId}/comments?locale=de-DE&status=pending&offset=0` |

Antworten stehen unter `data`, Fehler unter `error`. Authentifizierte Antworten
verwenden `Cache-Control: no-store`. `pageKey` stammt aus der Seitenkonfiguration
bzw. Seitenliste; `postId` ist `data.posts[].id` oder `data.post.id`.

## Beiträge

Zuerst die Beitragsliste laden: Sie liefert `schemaHash` und die konfigurierten
Blog-Elemente. Beim Erstellen JSON mit diesem Hash senden:

```json
{
  "version": 0,
  "schemaHash": "HASH-AUS-DER-ANTWORT",
  "body": "Inhalt des neuen Beitrags.",
  "elements": {}
}
```

Nur der Editorinhalt ist fest vorgegeben. Zusätzliche Werte wie ein Titel gehören
gemäß Config in `elements`; formatierter Inhalt kann über `bodyDelta` im vorhandenen
Quill-Format gesendet werden. Erstellung speichert einen Entwurf, keine Veröffentlichung.
Administrator und Redakteur dürfen erstellen und vollständige Details lesen.
Moderatoren behalten die schreibgeschützte, reduzierte CMS-Beitragsansicht.

`q` sucht im angezeigten Beitragstitel, maximal 200 Zeichen. `%`, `_` und `!`
werden wörtlich behandelt. Ohne `q` bleibt die normale Liste erhalten.
Die Antwort enthält `posts`, `total`, `offset` und `limit` (50). Suche und Zählung
bleiben auf die ausgewählte Seite, das Blog-Thema und die Inhaltssprache begrenzt.

## Kommentare

Alle drei aktiven CMS-Gruppen dürfen über den Verwaltungsendpunkt Kommentare
einreichen und lesen. Für die Erstellung gilt dieselbe öffentliche Kommentar-
Policy wie für Besucher: veröffentlichter Beitrag, aktivierte Kommentarfunktion,
Freigabe oder Direktveröffentlichung entsprechend der CMS-Einstellung.
Ein Token umgeht keine Moderation. Der übergebene `authorName` ist der öffentliche
Anzeigename; administrative Rollen oder Freigabestatus können nicht mitgesendet werden.

```json
{
  "authorName": "Externer Autor",
  "body": "Mein Kommentar.",
  "requestId": "0123456789abcdef0123456789abcdef"
}
```

Für jeden neuen Kommentar eine zufällige 32-stellige Hex-Kennung erzeugen; bei
Netzwerkfehlern dieselbe Kennung und denselben Inhalt wiederverwenden. Dadurch
entstehen keine Duplikate. Antwort: `data.submitted` und `data.published`.
Rate-Limits, Eingabevalidierung sowie Seiten-/Sprachgrenzen gelten weiterhin.

Die Leseliste darf auch ausstehende und ausgeblendete Kommentare zurückgeben:
`status=pending|approved|hidden`, ohne Filter alle. Deaktivierte oder zurückgezogene
Beiträge behalten ihre moderierbaren Kommentare. Der öffentliche Besucherendpunkt
ohne `/admin` bleibt getrennt: Dort werden Session-Cookie und CSRF-Token verlangt,
und es werden ausschließlich freigegebene Kommentare ausgegeben.

## Prüfung

`composer test:external-blog-api` prüft Erstellung, Titelsuche, Leserechte,
Kommentar-Policy, Wiederholungen, Cookie-CSRF und Seiten-/Sprachtrennung mit
isolierter SQLite-Datenbank. `composer test:api-tokens` prüft die Token-Sicherheit.
