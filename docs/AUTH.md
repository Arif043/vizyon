# Authentifizierung

## Implementierter Umfang

Auth ist ein eigenständiges Feature mit Controllern, Doctrine-Entities,
Repositories, Services und Middleware. Die Datenbank ist MySQL; Geschäftsabfragen
und Schreiboperationen laufen ausschließlich über Doctrine ORM.
Es gibt JSON-Endpunkte und responsive PHP-Views unter `/login` und `/register`.
`/` zeigt ebenfalls die Anmeldung. Ein angemeldeter Benutzer sieht seine
Anmeldebestätigung und kann sich abmelden; ein Admin kann weitere Benutzer anlegen.

Der erste Benutzer wird bei der Ersteinrichtung automatisch Admin. Weitere
Benutzer kann nur ein angemeldeter Admin anlegen; sie erhalten normale Rechte.
Ein übermitteltes `admin`-Feld hat keinen Einfluss. Gruppenverwaltung,
Passwort-Reset und Benutzeränderungen sind noch nicht implementiert.

## Datenbank und Einrichtung

PHP ab 8.4 mit PDO-MySQL und Sessions wird benötigt. Die MySQL-Datenbank muss
vorhanden sein; ihre Tabellen werden durch Doctrine Migrations erstellt:

```sh
export DATABASE_URL='mysql://vizyon:password@127.0.0.1:3306/vizyon?charset=utf8mb4'
export AUTH_SETUP_TOKEN='a-private-random-secret-with-at-least-32-characters'
composer migrate
composer start
```

Sonderzeichen in URL-Zugangsdaten müssen URL-kodiert werden. Geheimnisse gehören
in die Deployment-Umgebung. `.env.example` dokumentiert die Variablen, wird aber
nicht automatisch eingelesen. Für lokales HTTP ausdrücklich
`AUTH_COOKIE_SECURE=false` setzen; produktiv HTTPS und Secure-Cookies verwenden.

## API-Ablauf

Die Registrierungsseite richtet auf einer leeren Installation den ersten Admin
mit Einrichtungsschlüssel ein. Nach dem Setup bleibt die öffentliche Registrierung
geschlossen. Angemeldete Admins können dort normale Benutzer anlegen. Die Oberfläche
fragt den Status über die Session-API ab; Serverrechte bleiben verbindlich.
Laden, Fehler mit Wiederholung, geschlossene Einrichtung und Erfolg werden im DOM
angezeigt. Eingaben bleiben bei Fehlern erhalten; erfolgreich registrierte
Passwörter und Einrichtungsschlüssel werden aus dem Formular gelöscht.

| Methode und Route | Verhalten |
| --- | --- |
| `GET /api/v1/auth/session` | Benutzer oder `null`, `csrfToken` und `registration` mit Setup-Verfügbarkeit und Konfigurationsstatus |
| `POST /api/v1/auth/setup` | Ersten Admin anlegen; CSRF- und Setup-Schlüssel erforderlich |
| `POST /api/v1/auth/login` | Anmelden; Benutzer und neuer CSRF-Token in der Antwort |
| `POST /api/v1/auth/logout` | Abmelden; neuer anonymer CSRF-Token in der Antwort |
| `POST /api/v1/admin/users` | Als Admin einen normalen Benutzer anlegen |

Zuerst Session und CSRF-Token abrufen. Cookies bei Folgeanfragen mitsenden.
Alle POST-Anfragen benötigen `X-CSRF-Token`; Setup zusätzlich `X-Setup-Token`.
Nach Login und Logout den neuen CSRF-Token verwenden. Setup meldet nicht
automatisch an. Setup, Login und Benutzeranlage akzeptieren JSON mit `email`
und `password`; neue Passwörter müssen 12 bis 72 Bytes lang sein.

Fehler verwenden `error.code` und `error.message`: ungültige Eingaben `422`,
falscher Login `401`, fehlende Rechte oder CSRF `403`, abgeschlossenes Setup
oder belegte E-Mail `409`, Versuchslimit `429`. Ohne ausreichenden Setup-Schlüssel
in der Serverkonfiguration bleibt Setup mit `503` deaktiviert.

## Sicherheits- und Konsistenzregeln

- Passwörter werden mit PHP `password_hash` gespeichert und bei Bedarf neu gehasht.
- Login und Logout wechseln die Session-ID und den CSRF-Token; Cookies sind
  HttpOnly und SameSite=Lax. Nach 30 Minuten Inaktivität verfällt die Anmeldung.
- Rechte werden aus dem Benutzer in der Datenbank geprüft, nicht aus Clientfeldern.
- Auth-Antworten erhalten `Cache-Control: no-store`.
- Die erste Erstellung schreibt Admin und den Singleton `auth_setup_claim`
  atomar. Dessen Primärschlüssel verhindert zwei erfolgreiche parallele Setups.
  Die Markierung bleibt bestehen, auch wenn später Benutzer gelöscht werden.
- Login und Setup teilen ein Limit von zehn Versuchen pro direkter Client-IP
  und Minute. Der Dateispeicher `var/auth-limits` ist für einen einzelnen Host
  ausgelegt. Mehrere Hosts benötigen einen gemeinsamen Limit-Speicher;
  Reverse-Proxy-Vertrauen muss explizit eingerichtet werden. Alte Limit-Dateien
  können im Betrieb entfernt werden, sobald kein aktives Zeitfenster besteht.

## Tests

`composer test:auth` prüft den Slim-Stack mit Doctrine und einer temporären
SQLite-Datenbank. Mit `TEST_DATABASE_URL` laufen dieselben Tests auf MySQL;
die Testdatenbank muss auf `_test` enden und darf keine Benutzer enthalten.
`php tests/auth-race.php` testet bei gesetzter MySQL-Test-URL zwei parallele
Setup-Anfragen in einer separat erzeugten Testdatenbank und entfernt diese danach.
`tests/Feature/Auth/http.php` prüft native Cookies und Session-Rotation mit
`AUTH_TEST_BASE_URL` gegen einen isolierten Server mit den Testbenutzern.
