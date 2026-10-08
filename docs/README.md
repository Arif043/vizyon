# Vizyon – Dokumentation

Vizyon ist ein intuitives, datengetriebenes CMS. Eine versionierte, IaC-artige
Konfigurationsdatei definiert die bearbeitbaren Inhalte und Elemente. Das CMS
interpretiert diese Definition und erzeugt daraus die redaktionelle Oberfläche.
Ein eigenständiges Frontend verbindet sich mit dem CMS und stellt Inhalte dar.

## Dokumente

| Dokument | Inhalt |
| --- | --- |
| [PRODUCT.md](PRODUCT.md) | Produktziel, Module, Arbeitsabläufe und offene Entscheidungen |
| [ARCHITECTURE.md](ARCHITECTURE.md) | MVC, Dienste, Datenhaltung und Verantwortlichkeiten |
| [CONFIGURATION.md](CONFIGURATION.md) | Deklarative Strukturdefinition und deren Lebenszyklus |
| [API.md](API.md) | Vorgeschlagener Vertrag zwischen Frontend und CMS |
| [DESIGN.md](DESIGN.md) | Rot-Weiß-Theme und Regeln für die CMS-Oberfläche |

## Stand und Verbindlichkeit

Die Dokumentation beschreibt das geplante Produkt; eine Implementierung besteht
noch nicht. Die gewünschten Module und die konfigurationsgetriebene Arbeitsweise
sind Anforderungen. Konkrete Dateiformate, API-Routen und Datenmodelle sind
Vorschläge, soweit sie ausdrücklich so bezeichnet sind.

Die Aussage „nichts über UI“ wird vorläufig so verstanden: Strukturdefinitionen
werden ausschließlich als Konfiguration gepflegt. Redakteure bearbeiten deren
Inhalte in einer generierten CMS-Oberfläche. Es gibt keinen Struktur- oder
Formularbaukasten in der Oberfläche. Falls ausschließlich dateibasierte
Inhaltspflege gemeint ist, muss dieser Arbeitsablauf angepasst werden.
