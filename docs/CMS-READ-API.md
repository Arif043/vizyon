# Website-Anbindung und Read-only-Datenzugriff

## Verantwortlichkeiten

Die Website kennt keine Datenbankverbindung, Doctrine-Entity oder Repository.
Sie verwendet den CMS-Vertrag `Vizyon\Api\CmsReader`; das CMS kapselt Abfragen,
Veröffentlichungsregeln und Medienauflösung. Im gemeinsamen PHP-Prozess ist
dies ein Methodenaufruf, kein HTTP-Selbstaufruf. Browserbasierte Funktionen wie
Kommentare und Statistik verwenden weiterhin ihre CMS-HTTP-Endpunkte.

```php
use Vizyon\Api\CmsReader;

final class JournalService
{
    public function __construct(private CmsReader $cms) {}

    public function posts(string $locale): array
    {
        return $this->cms->posts('journal', $locale);
    }
}
```

Der CMS-Container stellt den Vertrag bereit. `general()` liefert die feste
Website-Basis, `generalContent($locale)` konfigurierte globale Werte,
`page($key, $locale)` eine veröffentlichte Seite oder `null`,
`posts($key, $locale, $offset, $limit)` veröffentlichte Beiträge und
`post($key, $locale, $slug)` einen veröffentlichten Beitrag oder `null`.
Ergebnisse sind Datendokumente, keine verwalteten Doctrine-Objekte.

`page()` liefert `title`, `seo`, `sections`, `lastModified` (ISO-8601, letzter Speicherzeitpunkt) und ausschließlich die Medien der
freigegebenen Fassung. Desktop-/Mobile-Referenzen bleiben erhalten. Speichern
eines neueren Entwurfs verändert diese Ausgabe nicht. Fehlende Veröffentlichungen,
entfernte Seiten und inaktive Sprachen ergeben `null`. Der Website-Dienst bindet
diese Werte nach der Routenauflösung automatisch ins Template ein; eine statisch
registrierte Route bleibt auch ohne CMS-Veröffentlichung registriert.
`PreviewReader::previewPage()` ist der ausdrücklich getrennte Vertrag für
authentifizierte Vorschauwerkzeuge. Websites dürfen ihn nicht zur öffentlichen
Auslieferung verwenden; er ist kein öffentlicher HTTP-Endpunkt.
Routing und Sprachpräfixe bleiben dateibasiert im CMS-Router.

## Verbindungswahl innerhalb des CMS

Die gemeinsame Doctrine-Verbindung verwendet DBALs `PrimaryReadReplicaConnection`:

- Reine ORM-/Repository-Abfragen verwenden zuerst die Leseverbindung.
- `flush()`, Schreibanweisungen und Transaktionsbeginn wählen die Schreibverbindung.
- Innerhalb einer Schreibtransaktion laufen auch SELECTs auf der Schreibverbindung:
  Sperren, Berechtigungsprüfung und Änderung müssen denselben Zustand sehen.
- Nach einem Schreibzugriff bleibt die Verbindung für ihre Lebensdauer beim
  Writer, damit Folgeabfragen gerade gespeicherte Werte sehen. Eine frische
  Verbindung startet wieder beim Reader. Keine Aufteilung nur nach GET/POST.
- Scheitert der Reader, gibt es keinen stillen Rückfall auf den Writer.

Die Lesesitzung wird vor der ersten Abfrage serverseitig geschützt: MariaDB/MySQL
mit `SET SESSION TRANSACTION READ ONLY`, SQLite-Tests mit `PRAGMA query_only = ON`.
Diese Treiberinitialisierung ist die einzige dafür erforderliche direkte SQL;
fachliche Abfragen bleiben bei Doctrine. Siehe
[MariaDB-Zugriffsmodi](https://mariadb.com/docs/server/reference/sql-statements/administrative-sql-statements/set-commands/set-transaction)
und [SQLite query_only](https://www.sqlite.org/pragma.html#pragma_query_only).

## Deployment

`DATABASE_WRITE_URL` gehört dem schreibenden CMS-Zugang. Optional legt
`DATABASE_READ_URL` einen separaten Lesezugang zur **gleichen Datenbank** fest:

```dotenv
DATABASE_READ_URL=mysql://vizyon_reader:CHANGE_ME@127.0.0.1:3306/website?charset=utf8mb4
```

Für Produktion einen eigenen MariaDB-Benutzer ausschließlich mit `SELECT` auf
dieser Datenbank verwenden; keine globalen, FILE-, DDL- oder Schreibrechte.
Das Hosting muss diesen Benutzer bereitstellen. Die Implementierung legt keine
Konten an und verändert keine bestehenden Datenbankrechte.

Ohne separate URL verwendet das CMS dieselben Verbindungsdaten in einer zweiten,
dennoch Read-only-initialisierten Sitzung. Das ist kein Ersatz für eingeschränkte
Datenbankrechte. Eine konfigurierte Replica muss vollständig synchronisierte
Inhalte liefern; Replikation wird nicht durch Vizyon eingerichtet.

Diese PHP-API ist eine Architekturgrenze, keine Sandbox gegen bösartigen Code
im selben Prozess. Harte Isolation erfordert getrennte Prozesse und eine
HTTP-Anbindung ohne Datenbank-Zugangsdaten im Website-Prozess.

## Prüfen

`composer test:read-access` prüft geschützte ORM-Lesezugriffe, abgewiesene Writes,
Writer-Transaktionen, Read-after-write, Reconnect, Reader-Ausfall und die
Datenbankfreiheit der Website-Vorlage. Zusätzlich: `composer analyse`.
