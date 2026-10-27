# API-Zugänge für Fremdsysteme

## Identität und Rechte

API-Tokens gehören einem vorhandenen Benutzer und übernehmen **exakt dessen
aktuelle Gruppenrechte**, ohne Scopes oder eigene Rollen. Administratoren können
alle Verwaltungsfunktionen nutzen; Redakteure Beiträge verwalten und Kommentare
moderieren; Moderatoren Kommentare moderieren und Beitragsübersichten lesen. Die bestehende
Rollenprüfung bleibt auch für Bearer-Anfragen verbindlich.
Kommentarerstellung verwendet für alle drei Gruppen dieselbe Besucher-Policy,
ohne automatische Freigabe durch den Token.

Nur Administratoren verwalten Tokens unter **Benutzer und Gruppen → API-Zugänge**
am jeweiligen Benutzer. Für Integrationen empfehlen sich eigene Benutzer, damit
Zugriffe nicht an ein persönliches Mitarbeiterkonto gebunden sind.

## Erstellen und Widerrufen

- Name des Fremdsystems und Ablaufdatum festlegen. Standard: 90 Tage,
  maximal 366 Tage ab Erstellung; das UI nutzt das Ende des gewählten UTC-Tages.
- Der vollständige Token wird nur in der Erstellungsantwort angezeigt. Beim
  Schließen des Dialogs und bei Abmeldung wird er aus dem DOM entfernt.
- Vizyon speichert ausschließlich einen SHA-256-Hash des zufälligen Tokens,
  Benutzerzuordnung, Namen, Ablauf, Widerruf und letzte Verwendung. Der geheime
  Anteil besitzt 256 Bit Entropie; der Vergleich ist zeitkonstant.
- Widerruf wirkt für nachfolgende Anfragen, ebenso Sperrung, Löschung oder
  Gruppenänderung des Benutzers. Bereits laufende Anfragen sind nicht rückrufbar.
- Passwortänderungen widerrufen alle API-Tokens des betroffenen Kontos atomar.
  Auch ein Token, über den das eigene Passwort geändert wird, verliert danach
  seinen Zugriff. Die Passwort-Routen und erforderliche Bestätigung mit dem
  aktuellen Passwort stehen in [PASSWORD-CHANGE.md](PASSWORD-CHANGE.md).
- Höchstens 50 nicht widerrufene Tokens pro Benutzer; abgelaufene Tokens können
  ebenfalls widerrufen werden. Die Liste zeigt bis zu 100 Datensätze,
  nicht widerrufene zuerst. Letzte Verwendung bedeutet erfolgreiche
  Authentifizierung und wird höchstens einmal pro Minute gespeichert.
- Nach einem unklaren Netzwerkfehler zuerst die Liste aktualisieren. Unbekannte
  neue Tokens widerrufen und bewusst einen Ersatz erstellen: Ein verlorenes
  Erstellungsresultat kann nicht erneut ausgelesen werden.

## API-Verwendung

Für neue Fremdsysteme bietet die [High-Level-API](INTEGRATION-API.md) unter
`/api/v1/integration` einfachere Payloads ohne interne Config- und Versionstokens.
Sie akzeptiert ausschließlich Bearer-Tokens. Die folgenden Verwaltungsendpunkte
bleiben kompatibel und unterstützen weiterhin sowohl Browser- als auch Token-Zugriff.

```sh
curl --fail-with-body https://example.org/api/v1/admin/content \
  -H 'Authorization: Bearer <API-TOKEN>'
```

Bearer-Authentifizierung gilt für `/api/v1/admin/*`, `/api/v1/integration/*` und `/api/v1/dashboard`,
einschließlich eines konfigurierten `APP_BASE_PATH`. Es werden dieselben Endpunkte
und JSON-/Multipart-Formate wie im CMS verwendet. Ein Redakteur erstellt Beiträge
beispielsweise über `POST /api/v1/admin/content/{pageKey}/blog`; zuerst Kontext
und `schemaHash` laden, dann `version: 0`, `body` und konfigurierte Elemente senden.

Beitragssuche (`q`), Beitragsdetails sowie Kommentarerstellung und -listen sind
in [EXTERNAL-BLOG-API.md](EXTERNAL-BLOG-API.md) mit Payloads und Rechten beschrieben.
Die bestehende Verwaltungsroute für Kommentare akzeptiert dafür zusätzlich `POST`.

Für Bearer-Anfragen sind weder Cookies noch CSRF-Token nötig. Sie öffnen keine
PHP-Session und ändern keine Browser-Anmeldung. Cookie-basierte Mutationen bleiben
CSRF-geschützt. Ungültige oder mehrfach übermittelte Authorization-Header führen
zu HTTP 401, ohne Rückfall auf eine eventuell vorhandene Browser-Session.
Tokens in URLs oder Formularfeldern authentifizieren nicht. Browser-Login,
Setup, Logout, Session-Endpunkt und öffentliche Besucherformulare akzeptieren
keine Bearer-Authentifizierung. Es wird kein permissives CORS eingeführt.

## Verwaltungsendpunkte

Alle drei Endpunkte erfordern Administratorrechte, auch mit Bearer-Token:

| Methode | Pfad | Ergebnis |
| --- | --- | --- |
| GET | `/api/v1/admin/users/{id}/tokens` | Benutzer und nicht geheime Token-Metadaten |
| POST | `/api/v1/admin/users/{id}/tokens` | `{name, expiresAt?}`; HTTP 201 mit `plainToken` und Metadaten |
| POST | `/api/v1/admin/users/{id}/tokens/{tokenId}/revoke` | Idempotenter Widerruf und aktualisierte Liste |

`expiresAt` verwendet ISO-8601 mit Sekunden und expliziter Zeitzone, z. B.
`2027-01-15T23:59:59Z`. Unbekannte Felder, insbesondere eigene Berechtigungen,
werden abgewiesen. Token- und Benutzerzuordnung werden serverseitig geprüft.

## Deployment und Sicherheit

Migration `Version20261027090000` nach Datenbanksicherung ausführen. Sie ergänzt
nur `auth_api_tokens`, mit indiziertem Besitzer und `ON DELETE CASCADE`.
Danach Core-Assets im Website-Projekt aktualisieren (`composer assets`).

HTTPS ist verpflichtend; nur echte Loopback-Anfragen an localhost/127.0.0.1/::1
dürfen zur lokalen Entwicklung HTTP verwenden. Hinter einem TLS-Proxy muss die
vertrauenswürdig konfigurierte Server-Umgebung den HTTPS-URI korrekt liefern;
beliebige `X-Forwarded-Proto`-Header werden ausdrücklich nicht vertraut.
Die vorhandenen `.htaccess`-Dateien leiten Authorization an CGI/FastCGI weiter.

Tokens sind Geheimnisse: nicht in Frontend-Bundles, Logs, URLs, Repositorys oder
Screenshots ablegen. Fremdsysteme speichern sie serverseitig. Reverse-Proxy und
Webserver sollten Authorization redigieren und geeignete Anfragelimits setzen.
Antworten mit Tokens oder authentifizierten Daten sind nicht cachebar.

## Prüfung

`composer test:api-tokens`, `composer test:api-token-migration` und `npm test`
prüfen Rollen, Identitätstrennung, CSRF, Widerruf, Ablauf, Löschung, Demotion,
Einmalanzeige, Transportvorgaben sowie Dialogzustände und Fehlerwiederherstellung.
