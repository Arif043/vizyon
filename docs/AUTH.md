# Authentifizierung

## Implementierter Umfang

Auth ist ein eigenständiges Feature mit Controllern, Doctrine-Entities,
Repositories, Services und Middleware. Die Datenbank ist MySQL; Geschäftsabfragen
und Schreiboperationen laufen ausschließlich über Doctrine ORM.
Es gibt JSON-Endpunkte und responsive PHP-Views unter `/admin/login` und `/admin/register`.
`/admin` zeigt die CMS-Startseite. Alte `/login`-/`/register`-Links leiten mit 301 um.
Nach Anmeldung öffnet sich bei eingerichteter Website direkt das Dashboard;
Administratoren können dort weitere Benutzer anlegen.

Der erste Benutzer wird bei der Ersteinrichtung automatisch Admin. Weitere
Benutzer kann nur ein angemeldeter Admin anlegen und einer Gruppe zuweisen.
Ein übermitteltes `admin`-Feld hat keinen Einfluss. Vollständige Namen sind bei
Registrierung und Benutzeranlage Pflicht (1–200 Unicode-Zeichen). Anmeldung
erfordert nur Benutzername und Passwort. Betreiber können bestehende Administratoren
mit `vizyon admin:recover BENUTZERNAME` lokal wiederherstellen. Alte Sitzungen und
API-Tokens werden widerrufen; Ablauf und Grenzen: [RELEASE.md](RELEASE.md).

Bei der Erstregistrierung kann ein optionaler [Tabellenpräfix](TABLE-PREFIX.md)
festgelegt werden. Er gilt auch für Verknüpfungstabellen und die Migrationshistorie.
Bestehende Installationen behalten ohne neue Konfiguration ihre Tabellennamen.

## Benutzernamen und Migration

Konten verwenden ausschließlich `username`, nicht mehr `email`. Benutzernamen
haben 3–64 Zeichen: ASCII-Buchstaben, Ziffern, Punkt, Unterstrich oder Bindestrich;
das erste Zeichen muss ein Buchstabe oder eine Ziffer sein. Sie werden kleingeschrieben,
äußere Leerzeichen entfernt und müssen eindeutig sein. Der vollständige Name bleibt
ein eigenes Feld. Kontakt-E-Mail-Adressen der Website sind davon nicht betroffen.

Vor `composer migrate` eine Datenbanksicherung erstellen. `Version20261028090000`
übernimmt den Teil vor `@` als Benutzername und entfernt die Konten-E-Mail-Spalte.
Ungeeignete Zeichen werden ersetzt; bei zu kurzen Namen gilt `user-ID`, bei
Kollisionen wird die Benutzer-ID angehängt. Passwörter, Gruppen, Benutzer-IDs,
Sitzungen und API-Token-Zuordnungen bleiben erhalten. Ein Rollback benötigt die
Sicherung, da ursprüngliche E-Mail-Adressen nicht rekonstruiert werden können.

API-Clients müssen `username` statt `email` senden und aus Benutzerantworten lesen:
`{"username":"ada.lovelace","password":"ein-langes-passwort"}`.
Ungültige Benutzernamen ergeben `422 invalid_username`, belegte
`409 username_exists`; ein reines `email`-Payload wird nicht mehr akzeptiert.

## Benutzergruppen

Fremdsysteme können dieselben Gruppenrechte über [API-TOKENS.md](API-TOKENS.md)
verwenden. Bearer-Tokens sind unabhängig von Cookie-Sessions und werden von
Administratoren pro Benutzer erstellt und widerrufen.

Jeder Benutzer gehört genau einer festen Gruppe an:

- **Administrator** (`administrator`): voller Zugriff auf alle CMS-Funktionen.
- **Redakteur** (`editor`): Beiträge erstellen, bearbeiten, veröffentlichen, zurückziehen und löschen; Kommentare moderieren und die Kommentarfunktion pro Beitrag einstellen; Termine verwalten. Standardgruppe neuer Benutzer.
- **Moderator** (`moderator`): ausschließlich Kommentare freigeben, ausblenden und löschen.

`UserGroup::permissions()` definiert zentral `manageWebsite`, `managePosts`,
`moderateComments` und `manageAppointments` (Administrator und Redakteur); `User::can()` verweigert unbekannte Rechte und inaktive Konten.
Die Session-API liefert die Rechte für die Oberfläche, die API prüft unabhängig
davon die aktuelle Datenbankgruppe. Änderungen wirken ohne erneute Anmeldung.
Nur Administratoren verwalten Seiten, Abschnitte, allgemeine Inhalte, Kampagnen,
Statistik, Benutzer und Popups. Andere Gruppen sehen unter „Inhalt“ nur
Blog-Themen; Moderatoren erhalten Beitragskontext ohne Editorinhalt oder Medien.
Unter „Benutzer und Gruppen“ sehen Administratoren eine paginierte Benutzerliste
mit Namensfeld, Gruppenauswahl und AJAX-Speichern. Namen und Gruppen werden
atomar gespeichert. Löschen erfordert eine ausdrückliche Bestätigung und ist
endgültig; bestehende Sitzungen des gelöschten Kontos verlieren ihren Zugriff.
Gruppen selbst sind nicht frei editierbar. Unter jeder Gruppenauswahl (Bearbeiten
und „Benutzer anlegen“) erklärt ein Hinweis die Rechte der gewählten Gruppe; über
der Benutzerliste fasst „Was dürfen die Gruppen?“ alle drei zusammen. Beide Texte
kommen aus `UserGroup::description()` (auch in `groups` der Benutzer-API) und
müssen bei Änderungen an `permissions()` mitgepflegt werden.
Die Registrierung bietet Administratoren dieselbe Auswahl; öffentliche
Ersteinrichtung erzwingt immer Administrator, unabhängig von übermittelten Werten.

Die Migration `Version20261008100000` ersetzt das bisherige Admin-Feld: Admins
bleiben Administratoren, normale Benutzer werden Redakteure. Vor Deployment
`composer migrate` ausführen. Ein Rollback verliert die Unterscheidung zwischen
Redakteur und Moderator.

`Version20261008200000` ergänzt `fullName`. Namen vorhandener Benutzer bleiben
`null`, weil sie nicht bekannt sind; Administratoren können sie im Namensfeld
nachtragen. Neue Konten müssen einen Namen angeben. Rollback entfernt gespeicherte Namen.

## Passwort ändern

Alle Gruppen ändern ihr eigenes Passwort; Administratoren können alle Konten
zurücksetzen. Regeln, API, Sitzungs-/Token-Widerruf und Tests: [PASSWORD-CHANGE.md](PASSWORD-CHANGE.md).

## Datenbank und Einrichtung

PHP ab 8.4 mit PDO-MySQL und Sessions wird benötigt. Die MySQL-Datenbank muss
vorhanden sein; ihre Tabellen werden durch Doctrine Migrations erstellt:

```sh
export DATABASE_WRITE_URL='mysql://vizyon:password@127.0.0.1:3306/vizyon?charset=utf8mb4'
composer migrate
composer start
```

Sonderzeichen in URL-Zugangsdaten müssen URL-kodiert werden. Geheimnisse gehören
in die Deployment-Umgebung oder private projektlokale `.env`. Diese wird automatisch
geladen; bereits gesetzte Prozessvariablen haben Vorrang. Für lokales HTTP ausdrücklich
`AUTH_COOKIE_SECURE=false` setzen; produktiv HTTPS und Secure-Cookies verwenden.

## API-Ablauf

Die Registrierungsseite richtet auf einer leeren Installation den ersten Admin
ohne zusätzlichen Schlüssel ein. Nach dem Setup bleibt die öffentliche Registrierung
geschlossen. Angemeldete Admins können dort Benutzer mit Gruppenauswahl anlegen. Die Oberfläche
fragt den Status über die Session-API ab; Serverrechte bleiben verbindlich.
Laden, Fehler mit Wiederholung, geschlossene Einrichtung und Erfolg werden im DOM
angezeigt. Eingaben bleiben bei Fehlern erhalten; erfolgreich registrierte
Passwörter werden aus dem Formular gelöscht.

| Methode und Route | Verhalten |
| --- | --- |
| `GET /api/v1/auth/session` | Benutzer oder `null`, `csrfToken` und `registration.setupAvailable` |
| `POST /api/v1/auth/setup` | Ersten Admin anlegen; CSRF-Token erforderlich |
| `POST /api/v1/auth/login` | Anmelden; Benutzer und neuer CSRF-Token in der Antwort |
| `POST /api/v1/auth/logout` | Abmelden; neuer anonymer CSRF-Token in der Antwort |
| `GET /api/v1/admin/users?page=1` | Admin-Benutzerliste: `users`, `groups`, `page`, `pages`, `total`; maximal 50 Einträge |
| `POST /api/v1/admin/users` | Als Admin einen Benutzer mit optionalem `group` anlegen (Standard `editor`) |
| `POST /api/v1/admin/users/{id}/group` | Als Admin die Gruppe ändern: `{"group":"moderator"}` |
| `POST /api/v1/admin/users/{id}` | Als Admin Namen und Gruppe speichern: `{"fullName":"Ada Lovelace","group":"editor"}` |
| `POST /api/v1/admin/users/{id}/delete` | Als Admin das Konto endgültig löschen |

Zuerst Session und CSRF-Token abrufen. Cookies bei Folgeanfragen mitsenden.
Alle POST-Anfragen benötigen `X-CSRF-Token`.
Nach Login und Logout den neuen CSRF-Token verwenden. Setup meldet nicht
automatisch an: Die Registrierungsoberfläche meldet den neuen Administrator
anschließend über den Login-Endpunkt an. Session und Login liefern für angemeldete
Administratoren `onboardingRequired`, solange keine Standardsprache gespeichert
ist. Anonyme Sitzungen und andere Gruppen erhalten `false`; vor der Einrichtung
werden dafür keine noch fehlenden Einstellungstabellen gelesen.

Nach der Erstregistrierung folgt eine zweite Slide mit Standardsprache,
Zeitzone, Datums- und Uhrzeitformat. `POST /api/v1/admin/general/initialize`
verlangt alle vier Werte sowie optional die aktive Sprachliste; wie bei
Darstellungsänderungen werden die Einstellungen zusammen gespeichert und das
Routing automatisch veröffentlicht. Administratorrechte und CSRF sind Pflicht.
Erst danach führt die Oberfläche nach `/admin`. Unterbrochene Einrichtungen
werden nach Login oder Reload fortgesetzt, ohne ein neues Konto anzulegen.
Bestehende Installationen mit Standardsprache öffnen weiterhin sofort das
Dashboard. Bei der Benutzeranlage
durch einen Admin bleibt dessen Sitzung erhalten. Scheitert die automatische
Anmeldung nach dem Setup, führt die Wiederholung zur Anmeldung, nicht zur erneuten
Benutzeranlage. Setup, Login und Benutzeranlage akzeptieren JSON mit `username`
und `password`; Setup und Benutzeranlage benötigen zusätzlich `fullName`.
Neue Passwörter müssen 12 bis 72 Bytes lang sein.

Fehler verwenden `error.code` und `error.message`: ungültige Eingaben `422`,
falscher Login `401`, fehlende Rechte oder CSRF `403`, abgeschlossenes Setup
`409`, belegter Benutzername `409 username_exists`, Versuchslimit `429`.
Ungültige Gruppen ergeben `422 invalid_group`, unbekannte Benutzer `404 user_not_found`,
die Herabstufung oder Löschung des letzten aktiven Administrators `409 last_administrator`.
Ungültige Namen ergeben `422 invalid_full_name`.
Benutzerantworten enthalten `username`, `fullName`, `group`, `groupLabel` und ein daraus abgeleitetes
`admin`-Feld für bestehende Clients; niemals Passwort-Hashes.

## Sicherheits- und Konsistenzregeln

- Auf einer leeren Installation kann jeder mit Zugriff auf das CMS den ersten
  Administrator anlegen. Die Ersteinrichtung vor öffentlicher Freigabe durchführen
  oder den Zugriff bis dahin auf ein vertrauenswürdiges Netz beschränken.
- Passwörter verwenden `password_hash` mit individuellem Salt und einem
  [installationsbezogenen Pepper](PASSWORD-PEPPER.md). Bestehende Hashes werden
  nach erfolgreichem Login automatisch umgestellt; die private Schlüsseldatei
  muss separat gesichert werden.
- Login und Logout wechseln die Session-ID und den CSRF-Token; Cookies sind
  HttpOnly und SameSite=Lax. Nach 30 Minuten Inaktivität verfällt die Anmeldung.
- Rechte werden aus dem Benutzer in der Datenbank geprüft, nicht aus Clientfeldern.
- Benutzeränderungen und Löschungen sperren innerhalb einer ORM-Transaktion den permanenten
  Setup-Datensatz. So können parallele Herabstufungen und Löschungen nicht alle aktiven Admins
  entfernen. Geänderte Rechte gelten ab der nächsten Anfrage, ohne erneuten Login.
  Selbstlöschung ist nur erlaubt, wenn ein anderer aktiver Administrator bleibt.
- Auth-Antworten erhalten `Cache-Control: no-store`.
- Die erste Erstellung schreibt Admin und den Singleton `auth_setup_claim`
  atomar. Dessen Primärschlüssel verhindert zwei erfolgreiche parallele Setups.
  Die Markierung bleibt bestehen, auch wenn später Benutzer gelöscht werden.
- Login und Setup teilen ein Limit von zehn Versuchen pro Client-Adresse und
  Minute, dazu zwanzig Versuche pro Benutzername über alle Adressen hinweg.
  IPv6-Clients zählen pro /64-Netz. Der Dateispeicher `var/auth-limits` ist für
  einen einzelnen Host ausgelegt; mehrere Hosts benötigen einen gemeinsamen
  Limit-Speicher. Abgelaufene Limit-Dateien werden automatisch entfernt.
- Hinter Reverse-Proxy oder CDN `TRUSTED_PROXIES` setzen (IP-Adressen oder
  CIDR-Bereiche, kommagetrennt). Nur dann wird `X-Forwarded-For` ausgewertet,
  und zwar der letzte Eintrag, der kein vertrauenswürdiger Proxy ist. Ohne
  diese Einstellung zählen alle Besucher hinter dem Proxy als eine Adresse.

## Tests

`composer test:usernames` prüft die Benutzernamenregeln und API-Eingaben.
`composer test:username-migration` prüft die Übernahme bestehender Konten,
Namenskollisionen sowie den Erhalt von Passwörtern und Token-Zuordnungen.

`composer test:users` prüft Namensvalidierung, Registrierung, Änderungen,
Admin-Rechte, CSRF, Löschung, Sitzungsentzug und Erhalt des letzten Admins.
`node --test tests/groups-ui.mjs` prüft die AJAX-Zustände und Löschbestätigung.
`composer test:groups` prüft die drei Gruppen, Erstellung, Liste, Validierung,
CSRF, Berechtigungen, sofortigen Rechteverlust und Schutz des letzten Admins.
`composer test:auth` prüft den Slim-Stack mit Doctrine und einer temporären
SQLite-Datenbank. Mit `TEST_DATABASE_URL` laufen dieselben Tests auf MySQL;
die Testdatenbank muss auf `_test` enden und darf keine Benutzer enthalten.
`php tests/auth-race.php` testet bei gesetzter MySQL-Test-URL zwei parallele
Setup-Anfragen in einer separat erzeugten Testdatenbank und entfernt diese danach.
`tests/Feature/Auth/http.php` prüft native Cookies und Session-Rotation mit
`AUTH_TEST_BASE_URL` gegen einen isolierten Server mit den Testbenutzern.
