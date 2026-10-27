# Frontend- und Verwaltungs-API

## Öffentliche Website

Serverseitiger Website-Code verwendet `Vizyon\Api\CmsReader`, niemals Doctrine
oder eigene Datenbankzugriffe. Der registrierte Website-Dienst bindet veröffentlichte
Seitendaten nach der Routenauflösung automatisch in die Website-Templates ein.

- `general()`: feste Website-Einstellungen und optimierte Medien-URLs.
- `generalContent($locale)`: gespeicherte konfigurierte globale Werte.
- `page($key, $locale)`: veröffentlichter Seitenstand oder `null`.
- `posts($key, $locale, $offset, $limit)`: veröffentlichte Beiträge.
- `post($key, $locale, $slug)`: veröffentlichter Beitrag oder `null`.

`page()` liefert `title`, `seo`, `sections` und eine nach Medien-ID indizierte
`media`-Map. Abschnittswerte verwenden Config-Schlüssel, Container enthalten
`{id, elements}`; wiederholbare Container und Bilderserien sind geordnete Listen.
Medien behalten die optionale `mobile`-Referenz. Labels sind Anzeigenamen, keine
öffentlichen Routen. Vorschauwerkzeuge verwenden den getrennten `PreviewReader`;
öffentliche Auslieferung darf daraus keine Entwürfe übernehmen.
Details: [CMS-READ-API.md](CMS-READ-API.md) und [CONFIGURATION.md](CONFIGURATION.md).

## Geschützte Seitenbearbeitung

Alle Routen liegen unter `/api/v1/admin/content` und prüfen Benutzerrechte.
Schreibaktionen benötigen bei Cookie-Authentifizierung einen CSRF-Token.
Seiten- und Abschnittsänderungen sowie Veröffentlichungen sind Administratoren vorbehalten.
Die Inhaltssprache wird mit `?locale=de-DE` übergeben.

| Methode und Pfad | Verhalten |
| --- | --- |
| `GET /` | Konfigurierte Seiten auflisten |
| `GET /{key}` | Titel, SEO, Abschnitte und Entwurfs-/Veröffentlichungsstatus laden |
| `POST /{key}` | Titel und SEO als Entwurf speichern |
| `POST /{key}/sections/{section}` | Vollständigen Abschnitt samt Medien als Entwurf speichern |
| `POST /{key}/publish` | Vollständige gespeicherte Seite veröffentlichen |
| `POST /{key}/unpublish` | Veröffentlichung zurückziehen, Entwurf erhalten |

Metadaten verwenden `{title, seo, version, schemaHash}`. Abschnitte verwenden
ein Multipart-Formular: `payload` enthält JSON mit `{elements, version, schemaHash}`;
Uploads werden als `f0`, `f1` usw. übergeben und in Elementen referenziert.
Veröffentlichungsaktionen akzeptieren ausschließlich `{version, schemaHash}`.
Container werden innerhalb des Abschnitts ergänzt, umsortiert oder entfernt;
es gibt keine separaten generischen Instanz-Schreibendpunkte.

Die Antwort liefert den neuen Stand unter `data`. Beispielhafte Feldfehler:
`elements.cards.<id>.elements.title`, `elements.image.mobile` oder bei einer
Seitenveröffentlichung `sections.hero.elements.title`. Fehler stehen unter
`error.code`, `error.message` und gegebenenfalls `error.fields`.

## Weitere Schnittstellen

- Eigene Passwörter und Administrator-Resets: [PASSWORD-CHANGE.md](PASSWORD-CHANGE.md).
- Öffentliche Gastkommentare und Moderation: [COMMENTS.md](COMMENTS.md).
- Blogbearbeitung und Veröffentlichung: [BLOG.md](BLOG.md).
- High-Level-API für Fremdsysteme: [INTEGRATION-API.md](INTEGRATION-API.md).
- Benutzergebundene Bearer-Tokens: [API-TOKENS.md](API-TOKENS.md).
- Zustimmungspflichtige Website-Statistik: [STATISTICS.md](STATISTICS.md).
- Zeitgesteuerte Popup-Auslieferung: [POPUPS.md](POPUPS.md).

## Fehler, Konsistenz und Caching

`401`/`403` verweigern Anmeldung/Rechte, `404` bezeichnet fehlende Inhalte,
`409` veraltete Versionen oder geänderte Configs, `422` Feldvalidierung und
`429` begrenzte Aufrufraten. Unbekannte JSON-Felder werden abgewiesen.
Kein Fehler darf interne Pfade, Passwort-Hashes oder Secrets ausliefern.

Medien werden vor Inhaltsänderungen vollständig optimiert. Eine fehlerhafte
Datei verwirft den gesamten Speichervorgang. Originale bleiben nicht gespeichert.
Alte Derivate werden erst gelöscht, wenn weder Entwürfe noch öffentliche Fassungen
sie referenzieren. Beide responsive Varianten folgen denselben Regeln.

CMS-/Auth-Antworten verwenden `no-store`. Öffentliche Website-Antworten verwenden
standardmäßig `public, max-age=300`; eigene Templates können das überschreiben.
Es gibt keine automatische Invalidierung fremder CDN-/Reverse-Proxy-Caches.
Eine Veröffentlichung kann dort bis zum Ablauf der Cachefrist sichtbar werden.
