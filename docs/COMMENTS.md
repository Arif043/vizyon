# Optionale Blog-Kommentare

## Aktivieren

Kommentare werden ausschließlich pro Beitrag im CMS unter „Beitragsliste →
Kommentare“ eingestellt. Die Config definiert nur das Blog-Thema und dessen
Inhaltsstruktur. Alte `commentsEnabled`-Config-Schlüssel werden aus
Kompatibilitätsgründen akzeptiert, aber ignoriert.

Änderungen wirken sofort, ohne erneute Veröffentlichung. Deaktivieren entfernt weder
gespeicherte Kommentare noch deren Moderationsstatus. Auf der Website werden
dann weder Kommentare noch Formular angezeigt, auch direkte Schreibanfragen
werden abgewiesen. Im CMS bleiben vorhandene Kommentare verwaltbar.

## Schreiben und Freigeben

Besucher können veröffentlichte Beiträge ohne CMS-Konto kommentieren. Erfasst
werden ein frei gewählter Anzeigename (2–100 Zeichen) und Klartext (1–5.000 Zeichen).
Namen sind nicht verifiziert. Keine E-Mail-Adresse, kein HTML und keine Anhänge.
In der Kommentarverwaltung jedes Beitrags steht eine feste Auswahl:

- **Deaktiviert:** Keine öffentlichen Kommentare und kein Formular; gespeicherte Kommentare bleiben verwaltbar.
- **Mit Freigabe veröffentlichen:** Standard für neue und bestehende Beiträge; neue Kommentare bleiben `pending`, bis sie freigegeben werden.
- **Direkt veröffentlichen:** Neue Kommentare sind sofort `approved` und öffentlich sichtbar.

„Einstellung speichern“ wirkt per Ajax sofort, ohne den Beitrag erneut zu
veröffentlichen. Eine Config-Freigabe ist nicht erforderlich. Die Einstellung gilt
pro Beitrag und Inhaltssprache. Bestehende Kommentare behalten bei einem
Moduswechsel ihren Status; ausstehende Kommentare werden nicht rückwirkend
freigegeben. Besucherhinweis und Erfolgsnachricht erklären den gewählten Ablauf.

Rechts in jeder Zeile der Beitragsliste öffnet „Kommentare“ eine eigene Ansicht
unter `#content/<pageKey>/blog/posts/<postId>/comments`, mit Statusfilter,
Pagination und Zurücklink zur Beitragsübersicht. Der Beitragseditor zeigt und
lädt keine Kommentare.
Administratoren, Redakteure und Moderatoren können freigeben, ausblenden und nach
Bestätigung löschen. Moderatoren erhalten dadurch keine Schreibrechte für den
Beitrag selbst. Die Aktionen erfolgen per Fetch, ohne Seitenreload und ohne
ungespeicherte Editorinhalte zu verwerfen. Fehler erhalten Eingaben; Konflikte
fordern ein Neuladen der Kommentarliste statt automatischem Überschreiben.

Kommentare gehören dauerhaft zur Beitrags-ID, nicht zum Slug: Titeländerungen
oder erneutes Veröffentlichen erzeugen keine neuen Diskussionen. Seiten-Key,
Thema und Inhaltssprache bleiben isoliert. Zurückziehen eines Beitrags sperrt
auch dessen öffentliche Kommentare. Löschen entfernt die zugehörigen Kommentare.

## Frontend-Integration

`PublishedBlog::post()` liefert `commentsEnabled`. Nur wenn es `true` ist,
das Core-Partial `templates/website/comments.php`, `css/comments.css` und
`js/comments/public.js` einbinden. Das Partial erwartet `$basePath`, `$pageKey`,
`$locale`, `$blogPost` und `$escape`. Beim Composer-Paket liegen die Assets
normalerweise unter `/assets/vizyon`; im Core-Checkout unter `/assets`.
Das Modul initialisiert `[data-public-comments]` automatisch.
Die Beispielwebsite enthält diese bedingte Anbindung bereits.

Öffentliche API unter `/api/v1/content/{key}/blog/{postId}/comments?locale=de-DE`:

- `GET`: aktivierter Zustand, ausschließlich freigegebene Kommentare, `total`,
  `offset`, `limit` (50) und `moderationRequired`; immer `no-store`, ohne Sitzung und ohne Cookie.
- `GET …/comments/token?locale=de-DE`: startet die Sitzung und liefert das sitzungsgebundene
  `csrfToken`. Erst unmittelbar vor dem Absenden abrufen, damit reine Leser kein Cookie erhalten.
- `POST`: JSON mit `authorName`, `body`, zufälligem 32-stelligem Hex-`requestId`
  sowie `X-CSRF-Token` und demselben Sitzungscookie. Antwort: `submitted: true`
  und `published` für den tatsächlichen Sichtbarkeitsstatus dieser Einreichung.

Bei Netzwerkfehlern dieselbe Anfragekennung wiederverwenden: Erfolgreiche
Einreichungen werden dadurch nicht doppelt gespeichert. Eine bewusste neue
Einreichung erhält eine neue Kennung. Öffentliche Antworten enthalten weder
unfreigegebene Texte noch administrative Versionen oder Anfragekennungen.

## Schutz und Verwaltung

Ein eigener atomarer IP-basierter Grenzwert erlaubt zehn neue Kommentare pro
Minute, unabhängig von Login-Versuchen. Die privaten Zähler liegen unter
`var/comment-limits` innerhalb der Installation; der Pfad ist fest vorgegeben.
Die Kommentartabelle speichert keine IP-Adressen; Zählerdateinamen sind gehasht.
Ausgewertet wird `REMOTE_ADDR`; `X-Forwarded-For` zählt nur, wenn die Gegenstelle in
`TRUSTED_PROXIES` steht (siehe `docs/AUTH.md`). IPv6-Clients teilen sich ein Budget pro
/64-Netz; abgelaufene Zählerdateien werden automatisch entfernt. Produktionscookies benötigen HTTPS.

Moderation verwendet `/api/v1/posts/{postId}/comments`.
`GET` unterstützt `offset` und optional `status=pending|approved|hidden`.
`POST /{commentId}/approve|hide|delete` verlangt Anmeldung sowie
`version` des Kommentars und den geladenen `schemaHash`. Kommentare ändern nicht
den Versionsstand des Beitragsentwurfs.
`POST /settings` speichert `commentMode=disabled|moderated|direct`, den
Beitrags-Versionsstand `version` und `schemaHash`. Bei Sitzung ist für beide
Schreibaktionen ein CSRF-Token nötig. Bearer-Clients verwenden dieselbe [Blog-API](BLOG-API.md).
Nur Administratoren und Redakteure dürfen diese Kommentar-Einstellung ändern.
Moderatoren können ausschließlich vorhandene Kommentare moderieren. Der Beitrags-
Versionsstand wird dabei aktualisiert, ohne Text oder Veröffentlichung zu ändern.
Veraltete Einstellungen werden mit HTTP 409 abgewiesen.

## Installation und Tests

Migration `Version20261022090000` ergänzt `cms_blog_comments`, einen anfänglichen
Versionsstandardwert, einen Sichtbarkeitsindex, eindeutige Anfragekennungen und
eine kaskadierende Beitragsreferenz. Vorhandene Inhalte werden nicht verändert.
Migration `Version20261023090000` ergänzt den Beitragsmodus mit sicherem
Standard `moderated`. Beide Migrationen müssen vor Auslieferung ausgeführt werden.

Tests: `composer test:blog-comments`, `composer test:blog-comment-migration` und
`node --test tests/comments-ui.mjs`. Sie verwenden temporäre Daten und testen
insbesondere Freigaben, optionale Nutzung, Rollen, CSRF, Rate-Limits,
wiederholte Anfragen, Feldfehler und Löschung.

Optionaler echter Browsertest mit isoliertem Chrome-Profil:
`BROWSER_CDP_URL=http://127.0.0.1:<debug-port> BLOG_TEST_PATH=/de/journal/mein-titel node tests/browser/comments.mjs`.
Er prüft die realen Eingabemasken und Moderationsbuttons, verwendet für
Schreibaktionen aber eine Mock-API und hinterlässt keine Kommentare in der Website.
