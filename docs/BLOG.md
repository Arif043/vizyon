# Blog pro Seite

## Konfiguration

Jede Seite und Unterseite kann ein Blog-Thema definieren:

```json
"journal": {
    "label": "Gartenjournal",
    "order": 2,
    "path": "/wissen/garten",
    "blog": { "topic": "gartenjournal", "label": "Gartenjournal" },
    "sections": {}
}
```

`topic` ist ein stabiler Schlüssel (`a-z`, Ziffern und Unterstriche, maximal 80
Zeichen). Das Label ist frei änderbar. „Blog“ ist eine eigenständige Section direkt
unterhalb von „Abschnitte“, kein Eintrag innerhalb der Abschnittsliste.
`#content/journal/blog` öffnet die Liste, `/posts/new` den neuen Beitrag
und `/posts/<id>` einen vorhandenen Entwurf.

Die bisherige Form `posts: {"enabled": true}` bleibt unterstützt; der Seiten-Key
wird dann als Thema verwendet. Neue Configs verwenden `blog`. Normale Abschnitte
können unabhängig davon ebenfalls den Key `blog` verwenden. Alte Links unter
`/sections/blog` werden weitergeleitet, sofern kein echter Abschnitt dieses Namens
existiert. Der Blog zählt nicht zur Anzahl der Seitenabschnitte.

## Bearbeitung und Sicherheit

Administratoren und Redakteure können anlegen, bearbeiten und nach Bestätigung
löschen. Moderatoren sehen Beiträge nur lesend. Titel (1–200 Zeichen), optionale
Kurzbeschreibung (500 Zeichen) und Klartext mit Absätzen (100.000 Zeichen) bilden
den ersten Editor. HTML und Uploads im Beitragstext werden nicht unterstützt.

Alle Aktionen erfolgen mit nativer Fetch-API ohne Seitenreload. Lade-, Leer-,
Fehler-/Wiederholen- und Erfolgszustände sind vorhanden. Ungespeicherte Änderungen
werden vor Navigation/Sprachwechsel geschützt; Feldfehler erhalten Eingaben.
Version und Config-Hash verhindern versehentliches Überschreiben bei Konflikten.

Doctrine speichert Beiträge in `cms_blog_posts`, getrennt nach Seiten-Key,
Thema und Sprache. Gleiche Themen auf verschiedenen Seiten teilen keine Beiträge.
Config-Entfernung oder Umbenennung löscht keine Daten, ordnet sie aber auch nicht
automatisch neu zu. Solche Änderungen benötigen eine bewusste Inhaltsmigration.
Listen liefern höchstens 50 Zusammenfassungen ohne Beitragstext; Pagination
erfolgt per `offset`. Schreibzugriffe benötigen Sitzung und CSRF-Token.

## API und Installation

Unter `/api/v1/admin/content/{key}/blog`:

- `GET ?locale=de-DE&offset=0`: Beitragsliste.
- `POST`: Beitrag anlegen (`version: 0`, `schemaHash`, `title`, `excerpt`, `body`).
- `GET /{id}?locale=de-DE`: Beitrag laden.
- `POST /{id}?locale=de-DE`: aktualisieren mit der geladenen Version.
- `POST /{id}/delete?locale=de-DE`: löschen mit `version` und `schemaHash`.

Die additive Migration `Version20261016090000` zuerst mit exportierter
`DATABASE_URL` über `composer migrate` ausführen. Bei Paketinstallationen danach
`composer assets` im Website-Projekt ausführen. Tests: `composer test:blog` und
`node --test tests/blog-ui.mjs`.

Beiträge bleiben Entwürfe; kein öffentlicher Endpunkt gibt sie automatisch frei.
Nur die ausdrücklich lokale Beispielwebsite rendert bis zu 50 Beitragsentwürfe.
Veröffentlichung, öffentliche Beitrags-URLs und Kommentarverwaltung sind noch
nicht Teil dieses Schritts. `commentsEnabled` schaltet daher noch keine Kommentare frei.
