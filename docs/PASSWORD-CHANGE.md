# Passwort ändern

Alle aktiven Benutzergruppen können über „Passwort ändern“ in der Kopfzeile ihr
eigenes Passwort ändern. Administratoren können zusätzlich in der Benutzerliste
das Passwort jedes Kontos setzen, auch das anderer Administratoren. Beim eigenen
Konto ist immer das aktuelle Passwort erforderlich, auch über die Admin-Route.
Es gibt kein Wiederholungsfeld; Anzeigen/Verbergen ist für beide Eingaben möglich.
Neue Passwörter müssen 12 bis 72 Bytes lang sein. Die bisherige Credential-Kodierung,
PHP-Hashing, zufälliges Salt und installationslokaler Pepper bleiben unverändert.

Passwort, Sitzungs-Widerrufszähler und Widerruf aller noch nicht widerrufenen
API-Tokens werden gemeinsam in einer Doctrine-Transaktion gespeichert. Berechtigungen
und Credential-Version werden unter Schreibsperre erneut geprüft. Scheitert der
Commit, bleiben bisheriges Passwort und Zugänge gültig. Es ist keine neue Migration
nötig; der bestehende `credentialVersion`-Zähler wird weiterverwendet.

Beim eigenen Wechsel per Browser bleiben nur diese Sitzung und ihre Identität
erhalten; Session-ID und CSRF-Token werden erneuert. Andere Sitzungen verlieren beim
nächsten Zugriff ihre Anmeldung. Ein Admin-Reset meldet den Admin nicht als Zielkonto
an. Ein Wechsel per Bearer-Token erneuert keine Cookie-Sitzung und widerruft auch den
aufrufenden Token, falls dieser dem geänderten Konto gehört. Bereits laufende
Anfragen können nicht rückwirkend gestoppt werden.

`POST /api/v1/admin/account/password` verwendet
`{"currentPassword":"bisheriges-passwort","password":"neues-passwort"}`.
`POST /api/v1/admin/users/{id}/password` verwendet für andere Konten
`{"password":"neues-passwort"}` und verlangt Administratorrechte.
Cookie-Anfragen benötigen `X-CSRF-Token`; Bearer-Zugriff verwendet die aktuellen
Benutzerrechte ohne Cookies/CSRF. Antworten liefern `{changed, userId, csrfToken}`
unter `data`; `csrfToken` ist nur nach eigenem Browserwechsel gesetzt. Clients
müssen dieses Token für weitere Schreibanfragen übernehmen. Antworten sind nicht
cachebar; Passwörter und Hashes werden nicht zurückgegeben.

Beide Routen teilen ein separates Budget von zehn Versuchen pro Benutzer und
Minute, unabhängig vom IP-Budget für Login/Setup. Falsches aktuelles Passwort
ergibt `422 current_password_invalid` mit Feldfehler. Weitere Fehler sind `401`
(Anmeldung erforderlich), `403` (Rechte/CSRF), `404` (Zielkonto fehlt), `422`
(ungültige Eingabe) und `429` (Versuchslimit). Es gibt keine automatische
Wiederholung: Nach einem unklaren Netzwerkfehler zuerst die Anmeldung mit dem
neuen Passwort prüfen, da die Änderung bereits erfolgt sein kann.

`php tests/password-change.php`, `php tests/password-change-api.php` und `npm test`
prüfen Rechte, CSRF, Token-/Sitzungswiderruf, Rollback, Rate-Limit und Dialogzustände.
