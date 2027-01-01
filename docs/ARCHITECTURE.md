# Architektur

## Technische Grundlage

PHP ab 8.4 und Slim bilden das Backend. MySQL ist die Datenbank.
Doctrine ORM übernimmt die Datenhaltung,
Doctrine Migrations die Schemaänderungen. Die Anwendung folgt strikt MVC mit
einer zusätzlichen Serviceschicht. Anwendungscode verwendet keine Symfony- oder
Laravel-Komponenten. Als ausdrücklich genehmigte Ausnahme werden die von
Doctrine-Paketen benötigten transitiven Symfony-Abhängigkeiten installiert.
HTML, CSS und modulares Vanilla JavaScript bilden die CMS-Oberfläche.

## Verantwortlichkeiten

Website-Integrationen beziehen Inhalte ausschließlich über die CMS-Verträge in
`src/Api/`, nicht über Doctrine. Die gemeinsame CMS-Persistenz trennt geschützte
Leseverbindungen von Schreibtransaktionen. Details und bewusste Konsistenz-
Ausnahmen: [CMS-READ-API.md](CMS-READ-API.md).

| Bereich | Aufgabe | Vorgesehener Ort |
| --- | --- | --- |
| Model | Entities, Repositories und Value Objects | `src/Feature/<Feature>/Model/` |
| Controller | HTTP-Eingaben entgegennehmen, Dienste aufrufen, Antworten erzeugen | `src/Feature/<Feature>/Controller/` |
| Service | Geschäftsregeln, Berechtigungen, Veröffentlichung und Transaktionen | `src/Feature/<Feature>/Service/` |
| View | Konfigurierte Felder zugänglich darstellen | `templates/<feature>/` |
| Konfiguration | Container, Routing und Middleware | `config/` |
| Assets | Zentrales Theme und JavaScript-Module | `public/assets/` |

Das Projekt ist Feature First organisiert: `Auth` kapselt Authentifizierung und
die erste Benutzeranlage; `System` enthält Statusrouten. Jedes Feature registriert
seine Routen und DI-Abhängigkeiten lokal. Gemeinsame HTTP- und Doctrine-Infrastruktur
liegt in `src/Shared/`; fachliche Regeln bleiben im jeweiligen Feature.
`Funnel` besitzt alles, was ein Funnel ist (Entitäten `Funnel`, `FunnelSetup`, `Contact`, `FunnelDay`, `FunnelPage`; Seiten und Vorlagen, Angebot, Kontakte, Zählung, Aufhänger,
Follow-up-Reihe, Abmeldung); `Download` kennt nur Dateien (Ablage, Auslieferung,
freie Downloads über die Schnittstelle `FreeDownloads`) und importiert weder
`Funnel` noch `Application` oder `Sale`.

Die Abhängigkeiten laufen in eine Richtung: `Application` und `Sale` nutzen
`Funnel`, `Funnel` nutzt `Email`. Was die Gegenrichtung wissen muss, fragt sie
über Schnittstellen, die beim Fragenden liegen und vom anderen Feature im
Container registriert werden:

| Schnittstelle | Liegt in | Implementiert von | Registrierung |
| --- | --- | --- | --- |
| `FunnelKind` (Schritte, Vorgaben, Ansicht) | `Funnel` | `Application`, `Sale` | Tag `funnel.kind` |
| `RevenueSource` | `Funnel` | `Application`, `Sale` | Tag `funnel.revenue` |
| `MailingAccess`, `EmailPreview`, `EmailUsage` | `Email` | `Funnel` | Container-ID der Schnittstelle |
MVC gilt innerhalb der Features weiterhin. Die ursprünglich flachen Pfade
in `AGENTS.md` wurden durch die ausdrückliche Feature-First-Vorgabe ersetzt.

Controller enthalten keine Geschäftslogik. Repositories kapseln Abfragen über
DQL oder QueryBuilder. Abhängigkeiten werden über Konstruktoren injiziert und
im Slim-Container registriert. Middleware übernimmt Authentifizierung, Logging
und bei Bedarf CORS; fachliche Rechte werden auch in Diensten geprüft.

## Konfiguration als Strukturquelle

Ein Konfigurationsdienst liest und validiert die Strukturdatei. Er erzeugt eine
unveränderliche, versionierte interne Definition, die Formulardarstellung und
Inhaltsvalidierung gemeinsam nutzen. Ein Renderer ordnet bekannte Feldtypen
vordefinierten Templates zu. Konfiguration enthält keinen ausführbaren PHP-
oder JavaScript-Code und lädt keine beliebigen Template-Dateien.

Das CMS rendert redaktionelle Strukturen. Das öffentliche Frontend rendert
die ausgelieferten Inhalte mit eigenen Komponenten. Stabile Seiten-,
Section- und Elementschlüssel verbinden beide Seiten; Labels sind
ausschließlich Anzeige. `general` definiert globale Elemente; `content` enthält
Seiten mit `sections`, deren `elements` rekursiv Container enthalten können.
Standardtitel/Favicon, allgemeines SEO, Social-Profile und Sprache/Darstellung
bleiben feste Systemfunktionen,
unabhängig von konfigurierten Elementen. Seitenspezifisches SEO ist konfigurierbar.
Die UI folgt der Hierarchie aus [NAVIGATION.md](NAVIGATION.md).

## Vorgeschlagenes Datenmodell

- `User`, `Group` und Gruppenzuordnungen bilden Identität und Rechte ab.
- Das vorhandene `WebsiteSettings` speichert die feste Website-Basis. Zusätzliche
  globale Werte werden getrennt gegen `general` validiert.
- `Page` referenziert einen konfigurierten Seitenschlüssel und trägt Website-Pfad sowie
  redaktionelle Metadaten. `SectionContent` gehört zu einer Seite und referenziert
  einen konfigurierten Section-Schlüssel.
- `Post` gehört zu genau einer freigegebenen Seite als Thema. Beiträge sind
  eigenständige Datensätze, keine Containerinstanzen oder Section-Elemente.
- `ContainerInstance` trägt stabile ID, Definitionspfad, Elterninstanz,
  Reihenfolge und gegebenenfalls einen vorgegebenen Config-Instanzschlüssel.
  Werte und Untercontainer gehören zur jeweiligen Instanz.
- Entwurf und veröffentlichte Fassung liegen in getrennten
  `ContentVersion`-Datensätzen; dies ist weiterhin ein Umsetzungsvorschlag.
- Eine Inhaltsversion speichert konfigurierte Feldwerte als Doctrine-JSON-Feld
  und referenziert die zugehörige Konfigurationsversion.
- `Comment` referenziert einen Beitrag und besitzt einen eigenen Moderationsstatus.
- Glossar und FAQ können Inhaltsarten nutzen; fachliche Eindeutigkeit und
  Ordnung werden durch eigene Dienste sichergestellt.
- Statistik erhält ein getrenntes Lesemodell, sobald Kennzahlen definiert sind.

Das Modell ist vorläufig. Häufig gefilterte, sortierte oder referenzierte Werte
sollten gezielt relational modelliert und indexiert werden; flexible JSON-Felder
ersetzen keine belastbaren Abfrage- und Integritätsregeln.

## Ziel-Komponenten des Interpreters

Loader und Schema-/Semantikvalidator erzeugen eine unveränderliche Definition
gemäß [CONFIGURATION.md](CONFIGURATION.md). Acht Typvalidatoren prüfen Werte;
der Container-Validator ruft sie rekursiv auf. Ein Resolver verbindet
Definitionspfad und Elterninstanz-IDs, niemals Labels oder Listenindex.
Instanzdienste prüfen Config-Aktionen, Rechte, Konflikte und Anzahlgrenzen.
Views erzeugen Eingaben/Listen; das Frontend rendert eigene Komponenten.
Dies sind Verantwortlichkeiten für die nächste Umsetzung, keine vorhandenen Klassen.

## Konsistenz und Änderungen

Mehrere zusammengehörige Schreiboperationen laufen in Doctrine-Transaktionen.
Eine Versionsnummer verhindert, dass konkurrierende Bearbeitungen unbemerkt
überschrieben werden. Veröffentlichung übernimmt eine validierte Fassung atomar.

Strukturänderungen und Datenbankmigrationen sind unterschiedliche Vorgänge.
Neue Felddefinitionen ändern nicht automatisch Datenbanktabellen. Entfernen,
Umbenennen oder Ändern eines Feldtyps erfordert einen expliziten Plan für
bestehende Daten. Die aktive Definition wird erst nach erfolgreicher Prüfung
und notwendiger Inhaltsmigration ersetzt.

## Sicherheitsgrenzen

Rechte gelten standardmäßig als verweigert und werden für jede Operation
geprüft. Frontend-Lesezugriffe erhalten nur freigegebene Inhalte. Vorschau und
Administration benötigen getrennte Berechtigungen. Passwörter werden gehasht,
Geheimnisse außerhalb der Strukturdatei verwaltet.

Templates escapen konfigurierte Texte als Klartext. Formatierte Beitragsinhalte
benötigen eine serverseitige Bereinigung mit explizit erlaubten Elementen;
sie sind kein zusätzlicher Elementtyp. Cookiebasierte Schreibzugriffe benötigen CSRF-
Schutz. Kommentarannahme und Anmeldung erhalten passende Rate Limits.

## Verifikation

Unit-Tests prüfen Konfigurationsregeln und Geschäftsabläufe. Integrationstests
prüfen Doctrine-Persistenz, Migrationen, Veröffentlichung und Konflikte.
HTTP-Tests prüfen Berechtigungen, Validierungsfehler und die Trennung zwischen
öffentlichen Daten und Entwürfen. PHPUnit ist der vorgeschlagene Teststandard.
