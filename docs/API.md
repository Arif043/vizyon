# Vizyon-API für Websites, Dashboard und externe Clients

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
| `POST /{key}` | Titel und SEO speichern und direkt sichtbar machen |
| `POST /{key}/sections/{section}` | Vollständigen Abschnitt samt Medien speichern und direkt sichtbar machen |
| `POST /{key}/publish` | Gespeicherte Seite anzeigen |
| `POST /{key}/unpublish` | Gespeicherte Seite ausblenden |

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

### llms.txt

Unter „Allgemein → llms.txt“ pflegen Administratoren eine websiteweite
Markdown-Übersicht. `GET` und `POST /api/v1/admin/settings/llms` liefern
`data.content`, `data.published` und `data.url`. Beim Speichern enthält JSON
das Feld `content`. Der Text beginnt mit einer Markdown-H1 und bleibt auf
65.535 Bytes begrenzt. Leerer Inhalt zieht die Datei zurück.

`GET /llms.txt` liefert gespeicherten Inhalt als UTF-8-Klartext. Ohne Inhalt
antwortet die Route mit HTTP 404. Unterverzeichnisinstallationen verwenden
`APP_BASE_PATH`. Bestehende Installationen führen vor dem Deploy die
Migration `Version20261203090000` aus und veröffentlichen die CMS-Assets neu.
Eine bereits physisch im DocumentRoot vorhandene Datei liefert der
Webserver direkt aus. Für die Pflege im CMS diese statische Datei zuerst übernehmen.

### E-Mail-Texte

`GET` und `POST /api/v1/admin/settings/mail-texts` lesen und speichern Betreff und
Text der Termin- und Download-Mails je Sprache. Details: [MAIL-TEXTS.md](MAIL-TEXTS.md).

### Weitere Funktionen

- Eigene Passwörter und Administrator-Resets: [PASSWORD-CHANGE.md](PASSWORD-CHANGE.md).
- Öffentliche Gastkommentare und Moderation: [COMMENTS.md](COMMENTS.md).
- Blogbearbeitung und Veröffentlichung: [BLOG.md](BLOG.md).
- Gemeinsame Blog- und Kommentar-Endpunkte: [BLOG-API.md](BLOG-API.md).
- Benutzergebundene Bearer-Tokens: [API-TOKENS.md](API-TOKENS.md).
- Zustimmungspflichtige Website-Statistik: [STATISTICS.md](STATISTICS.md).
- Zeitgesteuerte Popup-Auslieferung: [POPUPS.md](POPUPS.md).

Bewerbungs-Funnel (`/api/v1/applications/{id}`, `/api/v1/admin/applications`): [APPLICATIONS.md](APPLICATIONS.md#api).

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

## E-Mails

Die Admin-API des Bereichs „E-Mails“ (wiederverwendbare E-Mails, Versand, Sperrliste) steht in [EMAILS.md](EMAILS.md#api).

Einstellungen, Kontakte und freie Downloads liegen unter `/api/v1/admin/funnels/settings`, `…/choices` und
`…/contacts`; die öffentliche API unter `/api/v1/funnels`. Tabelle:
[FUNNELS.md](FUNNELS.md#api).

`POST /api/v1/admin/funnels/{id}` nimmt den Funnel als JSON, `POST /api/v1/admin/funnels/{id}/pages/{role}` eine
Seite (Vorlage, Adresse, Felder, Abweichungen, SEO). `variants` wirkt nur bei `optin`, `sales` und `apply`. Enthält eine Seite neue Bilder oder Videos,
ist der Body `multipart/form-data` mit `payload` (derselbe JSON) und den Dateien `f0`, `f1`, …, siehe
[FUNNELS.md](FUNNELS.md#bilder-und-videos-in-vorlagen).

`POST /api/v1/admin/funnels/{id}/economics` speichert Kosten und Auftragswert, siehe [FUNNELS.md](FUNNELS.md#kosten-und-umsatz).
Stufe der Wertleiter, „Danach“ und Funnels als Button-Ziel: [FUNNELS.md](FUNNELS.md#danach-verkettung-und-wertleiter).

## Verkauf und Zahlung

Endpunkte für Bestellungen, Produkte, öffentliche Seiten und den Zahlungs-Webhook: [SALES.md](SALES.md#api).
