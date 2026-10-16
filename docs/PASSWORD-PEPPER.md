# Passwort-Pepper pro Installation

Vizyon erzeugt beim ersten Passwort-Hashing 32 kryptografisch zufällige Bytes
mit `random_bytes(32)`. Neue Installationen tun dies bei der Erstregistrierung;
bestehende Installationen beim nächsten erfolgreichen Login oder einer Benutzeranlage.
Kein Schlüssel wird durch reine Website-Aufrufe oder fehlgeschlagene Logins erzeugt.

## Speicherung

Standard: `var/secrets/password-pepper`, außerhalb von `public/` und Git.
Das Verzeichnis ist nur für seinen Eigentümer zugänglich (`0700`), die Datei
verwendet `0600`. Der Speicherpfad ist fest `var/secrets` innerhalb der Installation.
Dateien/Verzeichnisse mit zu offenen Rechten oder Symlinks werden abgewiesen;
Speicherung innerhalb des konfigurierten Document Roots ist nicht erlaubt.

Ein Dateilock serialisiert parallele Erzeugung. Ein vollständig geschriebener,
synchronisierter temporärer Schlüssel wird atomar ohne Überschreiben veröffentlicht.
Der Schlüssel bleibt pro Installation unverändert; es gibt keine automatische Rotation.
Mehrere PHP-Instanzen derselben Installation müssen denselben privaten Speicher nutzen.
Ein unabhängiges Website-Projekt erhält einen eigenen Schlüssel.

## Hashing und Kompatibilität

Vor `password_hash()` wird das Passwort mit dem Pepper über HMAC-SHA384 verarbeitet
und Base64-kodiert. Das Ergebnis ist 64 ASCII-Zeichen lang und enthält keine Nullbytes;
es wird somit nicht durch bcrypts 72-Byte-Grenze abgeschnitten. `password_hash()`
erzeugt weiterhin automatisch einen individuellen zufälligen Salt.

Die bestehende Spalte `auth_users.passwordHash` speichert ein versioniertes Format
mit Algorithmuskennung, öffentlichem Schlüssel-Fingerabdruck und gesalzenem Hash.
Der Fingerabdruck ist kein Pepper und erlaubt die Erkennung einer falschen Schlüsseldatei.
API-Antworten enthalten weder Passwort-Hash noch Fingerabdruck oder Schlüssel.
Eine Datenbankmigration oder zusätzliche Salt-/Pepper-Spalte ist nicht erforderlich.

Alte PHP-Passwort-Hashes bleiben lesbar. Erst nach erfolgreicher Prüfung eines
aktiven Kontos wird dessen Hash mit Pepper neu gespeichert; dann folgt die Anmeldung.
Falsche Passwörter verändern nichts. Die bisherige Credential-Verarbeitung bleibt
für bestehende Konten kompatibel. Nicht angemeldete Altkonten bleiben bis zu ihrer
Umstellung weiterhin nur durch ihr bisheriges Passwort-Hashing geschützt.

## Ausfall und Backup

Fehlende, beschädigte, falsche oder unsicher berechtigte Schlüsseldateien ergeben
`503 password_pepper_unavailable`. Verifikation erzeugt niemals einen Ersatz.
Auch neue Benutzer und die Umstellung von Altkonten dürfen keinen neuen Schlüssel
anlegen, sobald ein Konto bereits einen peppergeschützten Hash besitzt. Diese
Prüfung erfolgt unter dem Dateilock über Doctrine auf der Schreibverbindung, nicht
über eine möglicherweise verzögerte Read Replica.

**Die Schlüsseldatei separat und geschützt sichern.** Nicht beim Bereinigen von
`var/` oder beim Deployment löschen. Zur Wiederherstellung sind die passende
Datenbank und der ursprüngliche Pepper erforderlich. Ein neu erzeugter Pepper
repariert bestehende Hashes nicht. Bei Kompromittierung sind ein geplanter Wechsel
und Passwort-Resets erforderlich; ein entsprechender Reset-Workflow ist noch
nicht implementiert.

Root-Anwendung und lokales `example` teilen bei Verwendung derselben Checkout-
Datenbank auch den Pepper. Eigenständige Deployments müssen ihre Speicherpfade
entsprechend konfigurieren, statt versehentlich mehrere Pepper für dieselben Konten zu nutzen.

## Tests

- `composer test:password-pepper`: Zufall, Salt, Parallelität, Isolation, Rechte,
  beschädigte/fehlende Dateien und Schutz des Document Roots.
- `composer test:password-pepper-http`: Legacy-Login, automatische Umstellung,
  stabile Hashes, Erstellungsblockade bei Schlüsselverlust und Backup-Wiederherstellung.

Grundlage: [OWASP Password Storage Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Password_Storage_Cheat_Sheet.html#pre-hashing-passwords-with-bcrypt).
