# Vizyon – Dokumentation

Vizyon ist ein intuitives, datengetriebenes CMS. Eine versionierte, IaC-artige
Konfigurationsdatei definiert die bearbeitbaren Inhalte und Elemente. Das CMS
interpretiert diese Definition und erzeugt daraus die redaktionelle Oberfläche.
Ein eigenständiges Frontend verbindet sich mit dem CMS und stellt Inhalte dar.

## Dokumente

| Dokument | Inhalt |
| --- | --- |
| [RELEASE.md](RELEASE.md) | Release-Kandidat, vollständige Prüfungen, Installation, Upgrade, Backup/Restore und Admin-Recovery |
| [PRODUCT.md](PRODUCT.md) | Produktziel, Module, Arbeitsabläufe und offene Entscheidungen |
| [ARCHITECTURE.md](ARCHITECTURE.md) | MVC, Dienste, Datenhaltung und Verantwortlichkeiten |
| [CONFIGURATION.md](CONFIGURATION.md) | Deklarative Strukturdefinition und deren Lebenszyklus |
| [NAVIGATION.md](NAVIGATION.md) | Haupttabs, PageNavigation und redaktionelle Ansichten |
| [CONTENT.md](CONTENT.md) | Implementierte Seitenübersicht und sprachabhängige Metadaten-Entwürfe |
| [PREVIEW.md](PREVIEW.md) | Private Vorschau ungespeicherter Änderungen für Seiten, Abschnitte, Beiträge, Popups und allgemeine Inhalte |
| [VISUAL-EDITOR.md](VISUAL-EDITOR.md) | Seite visuell bearbeiten: Felder auf der Website anklicken, Abschnitt daneben bearbeiten |
| [ELEMENT-FORMS.md](ELEMENT-FORMS.md) | Rekursive Eingabemasken, Abschnittsentwürfe und atomare Medienübernahme |
| [STATISTICS.md](STATISTICS.md) | Website-Erfassung, sechs Kennzahlen, Einwilligung und Statistikansicht |
| [API.md](API.md) | Vorgeschlagener Vertrag zwischen Frontend und CMS |
| [CMS-READ-API.md](CMS-READ-API.md) | Implementierte PHP-Lese-API, Website-Grenze und Read-only-Datenbankzugriff |
| [DESIGN.md](DESIGN.md) | Rot-Weiß-Theme und Regeln für die CMS-Oberfläche |
| [DEVELOPMENT.md](DEVELOPMENT.md) | PHP-/Composer-Setup und installierte Abhängigkeiten |
| [DOCKER.md](DOCKER.md) | Docker-Setup für Entwicklung und Test: App, MariaDB, Mailpit, Mail-Cron und Medien-Worker |
| [TESTING.md](TESTING.md) | Fakes und Stubs unter `src/Testing/`, Speicher-Datenbank und isolierte Test-App |
| [AUTH.md](AUTH.md) | Erste Admin-Anlage, Sessions, Berechtigungen und Auth-API |
| [PASSWORD-CHANGE.md](PASSWORD-CHANGE.md) | Eigene Passwortänderung, Admin-Resets und atomarer Sitzungs-/Token-Widerruf |
| [API-TOKENS.md](API-TOKENS.md) | Benutzergebundene API-Tokens, gleiche Gruppenrechte und Verwaltungsendpunkte |
| [GENERAL-MEDIA.md](GENERAL-MEDIA.md) | Standardtitel, Favicon und transparente Bild-/Video-Verarbeitung |
| [IMAGE-EDITOR.md](IMAGE-EDITOR.md) | Lokale Jimp-Bildbearbeitung vor dem gemeinsamen Formular-Upload |
| [GENERAL-SEO.md](GENERAL-SEO.md) | Fester allgemeiner SEO-Dialog, Speicherung und API |
| [GENERAL-PREFERENCES.md](GENERAL-PREFERENCES.md) | Feste Social-Profile und Sprach-/Darstellungsvorgaben, API und Tests |
| [MAIL-TEXTS.md](MAIL-TEXTS.md) | Bearbeitbare Betreffe und Texte der Termin- und Download-Mails, Platzhalter, API |
| [GENERAL-CONTENT.md](GENERAL-CONTENT.md) | Konfigurierte allgemeine Felder, sprachabhängige Werte und atomare Medienübernahme |
| [POPUPS.md](POPUPS.md) | Popup-Vorlagen, Kampagnenverwaltung, Zielseiten und zeitgesteuerte Veröffentlichung |
| [APPOINTMENTS.md](APPOINTMENTS.md) | Terminbuchung durch Besucher: fester Wochenplan mit Slots, Sperren, Benachrichtigung, Kalender-Abo und E-Mail-Versand |
| [DOWNLOADS.md](DOWNLOADS.md) | Dateien als Lead-Magnet: frei oder per Double-Opt-in, Website-Baustein, API und Kontakte mit CSV-Export |
| [EMAILS.md](EMAILS.md) | Bereich „E-Mails“: wiederverwendbare E-Mails, Systemtexte, Versand und Sperrliste |
| [FUNNELS.md](FUNNELS.md) | Funnels als Diagramm: Quellen, Lead-Magnet, Eintragungsseite, Dankeseite mit Angebot, Follow-up-E-Mails, Aufhänger und Zahlen je Schritt |
| [APPLICATIONS.md](APPLICATIONS.md) | Bewerbungs-Funnel |
| [SALES.md](SALES.md) | Verkaufs-Funnel mit Zahlung |
| [MULTILINGUAL.md](MULTILINGUAL.md) | Aktive Sprachen, CMS-Inhaltssprache und automatische URL-Präfixe |
| [WEBSITE-ROUTING.md](WEBSITE-ROUTING.md) | Gemeinsamer Document Root, `/admin`, Website-Templates und HTTP-Redirects |
| [PRIVATE-PACKAGE.md](PRIVATE-PACKAGE.md) | Privater Composer-Core, Website-Starter und Build/Deployment |
| [ROUTING-SNAPSHOT.md](ROUTING-SNAPSHOT.md) | Lokale Routingdatei, DB-freie Auflösung und atomare Veröffentlichung |
| [schema/cms-config.schema.json](schema/cms-config.schema.json) | Definitionsvertrag v1 als JSON Schema |
| [examples/greenpanorama.cms.json](examples/greenpanorama.cms.json) | Leistung-Container und alle acht Elementtypen |
| [examples/greenpanorama.values.json](examples/greenpanorama.values.json) | Getrennte Werte, Instanz-IDs und Reihenfolge |

## Stand und Verbindlichkeit

Die Dokumentation beschreibt das geplante Produkt. Das PHP-/Composer-Grundgerüst
und Auth-API sind eingerichtet. Auth nutzt Doctrine ORM mit MySQL;
Standardtitel, Favicon, allgemeiner SEO-Dialog und Medienverarbeitung sind implementiert.
Der Bereich „Inhalt“ bietet eine Config-basierte Seitenübersicht und Metadaten-Entwürfe.
Der vollständige Element-/Containerinterpreter und die übrigen Inhaltsmodule sind noch nicht implementiert.
Social-Media-Profile und Sprache/Darstellung sind implementiert und per AJAX editierbar.
Die gewünschten Module und die konfigurationsgetriebene Arbeitsweise
sind Anforderungen. Das Ziel-Config-Format v1 ist in CONFIGURATION.md festgelegt;
Schema/Beispiele beschreiben den vollständigen Zielvertrag; der aktuelle Katalog
unterstützt nur den in CONTENT.md dokumentierten Ausschnitt. Veröffentlichung
und die übrigen Inhaltsmodelle bleiben Umsetzungsvorschläge.

Strukturdefinitionen werden ausschließlich als Konfiguration gepflegt.
`general` enthält globale Elemente; `content` enthält Seiten mit SEO,
Beitragsfreigabe und Abschnitten. Abschnitte enthalten typisierte Elemente;
Container enthalten Elemente, Untercontainer und optional mehrere Instanzen.
Redakteure bearbeiten deren Werte in der CMS-Oberfläche. Seiten führen über
PageNavigation zu Sections und deren Elementen beziehungsweise zu Beiträgen
mit Texteditor und separat verlinkter Kommentarverwaltung. Standardtitel, Favicon, allgemeines SEO,
Social-Media-Profile und Sprache/Darstellung
bleiben feste Ausnahmen außerhalb der Config. Diese Dokumentationsänderung
verändert keine bestehenden Inhalte.
