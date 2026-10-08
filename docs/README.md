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
| [NAVIGATION.md](NAVIGATION.md) | Haupttabs, PageNavigation und redaktionelle Ansichten |
| [API.md](API.md) | Vorgeschlagener Vertrag zwischen Frontend und CMS |
| [DESIGN.md](DESIGN.md) | Rot-Weiß-Theme und Regeln für die CMS-Oberfläche |
| [DEVELOPMENT.md](DEVELOPMENT.md) | PHP-/Composer-Setup und installierte Abhängigkeiten |
| [AUTH.md](AUTH.md) | Erste Admin-Anlage, Sessions, Berechtigungen und Auth-API |
| [GENERAL-MEDIA.md](GENERAL-MEDIA.md) | Standardtitel, Favicon und transparente Bild-/Video-Verarbeitung |

## Stand und Verbindlichkeit

Die Dokumentation beschreibt das geplante Produkt. Das PHP-/Composer-Grundgerüst
und Auth-API sind eingerichtet. Auth nutzt Doctrine ORM mit MySQL;
Standardtitel, Favicon und die gemeinsame Medienverarbeitung sind implementiert.
Die dynamische Strukturinterpretation und die übrigen Inhaltsmodule sind noch nicht implementiert.
Die gewünschten Module und die konfigurationsgetriebene Arbeitsweise
sind Anforderungen. Konkrete Dateiformate, API-Routen und Datenmodelle sind
Vorschläge, soweit sie ausdrücklich so bezeichnet sind.

Strukturdefinitionen werden ausschließlich als Konfiguration gepflegt.
`general`, `pages` und `sections` definieren die bearbeitbaren Bereiche.
Redakteure bearbeiten deren Werte in der CMS-Oberfläche. Seiten führen über
PageNavigation zu Sections und deren Elementen beziehungsweise zu Beiträgen
mit Texteditor und Kommentaren. Das Blog-Konfigurationsmodell bleibt offen.
