# Tabellenpräfix

## Ersteinrichtung

Bei der Registrierung des ersten Administrators kann ein optionaler Präfix
gewählt werden, zum Beispiel `kunde_`. Dieser ergänzt die bisherigen Namen:

- `auth_users` → `kunde_auth_users`
- `cms_media` → `kunde_cms_media`
- `cms_blog_post_media` → `kunde_cms_blog_post_media`
- `doctrine_migration_versions` → `kunde_doctrine_migration_versions`

Leer bedeutet unveränderte Tabellennamen. Erlaubt sind maximal 16 ASCII-Zeichen:
Kleinbuchstaben, Ziffern und Unterstrich, mit einem Buchstaben beginnend.
Bei späterer Benutzeranlage wird das Feld nicht angezeigt. Nach abgeschlossener
Einrichtung kann der Präfix nicht über die API oder Oberfläche gewechselt werden.

`POST /api/v1/auth/setup` akzeptiert zusätzlich `tablePrefix`. Session-Status
enthält `registration.tablePrefix` und `registration.tablePrefixLocked`.
Bestehende Clients dürfen das Feld weglassen und behalten ihre bisherige Semantik.
CSRF-Prüfung und Versuchslimit gelten unverändert für die Einrichtung.

## Speicherung und Ablauf

Eine frische Installation benötigt keine vorab angelegten Tabellen. Der Session-
Endpunkt erkennt einen vollständig leeren Namensraum lesend; das Dashboard führt
zur Erstregistrierung. Erst eine gültige, CSRF-geprüfte Registrierung führt die
Doctrine-Migrationen aus und legt den Administrator an. Das gilt auch für einen
leeren oder per Umgebung vorgegebenen Präfix. Existieren einzelne eigene Tabellen
oder bereits eine Installationsdatei, gelten fehlende Tabellen als Fehler, nicht
als Freigabe für eine neue Installation.

Die private Datei `var/database/prefix.json` wird beim Start gelesen, bevor
Doctrine Tabellen abfragt. Sie enthält keine Zugangsdaten und muss mit der
Installation gesichert werden. Nicht beim Leeren von Caches entfernen!
CLI-Migrationen und HTTP-Anwendung verwenden dieselbe Auswahl.

Die Einrichtung wird mit `var/database/setup.lock` über PHP-Prozesse serialisiert.
Ein MariaDB-Advisory-Lock schützt die Vergabe desselben Präfixes auch über
verschiedene Projekte hinweg. Dafür wird die Schreibverbindung verwendet.
Ein gewählter neuer Präfix erhält einen eigenen Tabellensatz über die normale
Doctrine-Migrationshistorie. Bereits vorhandene Zieltabellen ergeben einen
Konflikt; sie werden nicht übernommen oder überschrieben. Vorhandene unpräfigierte
Tabellen und deren Daten bleiben unangetastet und werden nicht kopiert oder gelöscht.
Die bisherige, gegebenenfalls leere Bootstrap-Struktur bleibt daher erhalten.

Eine `pending`-Konfiguration kennzeichnet einen begonnenen Aufbau, ohne ihn für
normale Anfragen zu aktivieren. Nach erfolgreichen Migrationen wird die Datei
atomar auf `ready` umgestellt; anschließend wird der erste Admin angelegt.
Scheitert danach dessen Transaktion, kann die Registrierung im ausgewählten
Tabellensatz wiederholt werden. Unterbricht MariaDB eine DDL-Migration teilweise,
muss der Betreiber den Migrationsstatus prüfen und gegebenenfalls reparieren;
es gibt keine automatische Löschung und keine vorgetäuschte DDL-Rollback-Garantie.

## Betrieb und bestehende Installationen

Ohne Datei und ohne Umgebungsvariable gelten weiterhin die bisherigen Namen.
Bestehende Installationen werden nicht automatisch umbenannt oder migriert.
Für eine vorab konfigurierte Installation kann `DATABASE_TABLE_PREFIX=kunde_`
gesetzt werden; die Erstregistrierung führt die Migrationen aus. Die
Registrierung zeigt diesen Präfix schreibgeschützt an. Das ist auch nötig, wenn
die Datenbank bereits eine andere unpräfigierte Vizyon-Installation enthält.
Eine Variable, die einer gespeicherten Auswahl widerspricht, führt zum Abbruch.

`DATABASE_TABLE_PREFIX_DEFAULT` bietet dagegen nur einen editierbaren Vorschlag
für neue Installationen. Eine gespeicherte Auswahl hat Vorrang; der Vorschlag
sperrt das Registrierungsfeld nicht. `example2` schlägt damit `example2_` vor.

Doctrine-Metadaten präfigieren Entity- und Join-Tabellen; historische Migrationen
verwenden dieselbe Namensauflösung auch für Datenabfragen und explizite Constraints.
Die Versionsnummern bleiben unverändert. Lese- und Schreibverbindung verwenden
denselben Präfix; deren Benutzer benötigen Berechtigungen auf den neuen Tabellen.
Der Präfix ist eine Namenskonvention, keine zusätzliche Sicherheitsgrenze.

## Prüfung

- `composer test:table-prefix`: isolierte SQLite-Integration inklusive Ersteinrichtung,
  Kollision, Neustart, Login, Datenisolation und Migrationswiederholung.
- `php tests/table-prefix-mariadb.php`: mit gesetztem `DATABASE_WRITE_URL`; legt zufällig
  präfigierte Testtabellen in der konfigurierten MariaDB an und entfernt ausschließlich
  diese Tabellen anschließend. Keine zusätzlichen Datenbank-Berechtigungen erforderlich.
- `node --test tests/auth-redirect.mjs tests/Feature/Auth/navigation.mjs`: Feldsichtbarkeit
  und Übergabe ausschließlich bei der Erstregistrierung.
