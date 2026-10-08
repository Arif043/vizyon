# Deklarative CMS-Konfiguration

## Zweck und Status

Die IaC-artige Datei beschreibt den gewünschten Zustand der bearbeitbaren
Strukturen. Sie wird versioniert, geprüft und kontrolliert aktiviert. Inhalte
liegen in der Datenbank; ihre Struktur liegt in der Konfiguration.

JSON und der Pfad `config/cms.schema.json` sind Vorschläge. Das folgende Beispiel
setzt die vereinbarte Gliederung `general`, `pages` und `sections` um. Die
konkrete Feldsyntax ist ein Vorschlag und noch kein implementierter Vertrag.

## Gliederung

| Bereich | Definiert bearbeitbare Inhalte |
| --- | --- |
| `general` | Standardtitel, Favicon, Farbschema, allgemeine SEO-Tags, Kontaktinformationen und Öffnungszeiten |
| `pages` | Konkrete Seiten mit Titel, seitenspezifischen SEO-Tags, Section-Zuordnungen und Blog-Bereich |
| `sections` | Konkrete Abschnitte mit editierbaren Elementen, etwa Text, Bilder und Videos |

`pages` referenziert die passenden Definitionen in `sections` durch stabile
Schlüssel. Die Listenreihenfolge legt zunächst die Reihenfolge der Abschnitte
fest. Eine Änderung dieser Reihenfolge über die UI ist noch nicht vorgesehen.
Blogs erhalten noch kein endgültiges Schema. Fachlich gehören Beiträge zur
jeweiligen Seite, die ihr Thema bildet.

## Beispiel

```json
{
  "schemaVersion": 1,
  "revision": "2026-10-08.1",
  "general": {
    "default_title": { "type": "text", "label": "Standardtitel", "required": true },
    "favicon": { "type": "image", "label": "Favicon" },
    "color_scheme": { "type": "color_scheme", "label": "Farbschema" },
    "seo": { "type": "seo", "label": "Allgemeine SEO" },
    "contact": { "type": "contact", "label": "Kontaktdaten" },
    "opening_hours": { "type": "opening_hours", "label": "Öffnungszeiten" }
  },
  "pages": {
    "home": {
      "label": "Startseite",
      "title": { "type": "text", "label": "Titel", "required": true },
      "seo": { "type": "seo", "label": "Seitenspezifische SEO" },
      "sections": ["home_hero"],
      "blog": { "enabled": false }
    },
    "news": {
      "label": "Neuigkeiten",
      "title": { "type": "text", "label": "Titel", "required": true },
      "seo": { "type": "seo", "label": "Seitenspezifische SEO" },
      "sections": [],
      "blog": { "enabled": true }
    }
  },
  "sections": {
    "home_hero": {
      "label": "Titelbereich",
      "elements": {
        "headline": { "type": "text", "label": "Überschrift", "required": true },
        "intro": { "type": "textarea", "label": "Einleitung" },
        "image": { "type": "image", "label": "Titelbild" },
        "video": { "type": "video", "label": "Video" }
      }
    }
  }
}
```

Das vorläufige `blog.enabled` illustriert nur die Freigabe des Beiträge-Bereichs.
Ob später `blog`, `blogs` oder eine separate Definition verwendet wird, ist offen.
Systemfelder wie ID, Slug, Status, Versionsnummer und Zeitstempel verwaltet das
CMS separat. Die Beispielkonfiguration enthält Definitionen, keine gespeicherten
Redaktionswerte und keine Benutzerrechte.

## Begriffe und Regeln

| Schlüssel | Bedeutung |
| --- | --- |
| `schemaVersion` | Version des Dateiformats; nicht unterstützte Versionen werden abgewiesen |
| `revision` | Eindeutige Revision der Strukturdefinition; Aktivierung erfasst zusätzlich deren Hash |
| `label` | Verständliche Bezeichnung für die CMS-Oberfläche |
| `type` | Bekanntes Eingabeelement mit festgelegtem Datenformat |
| `required` | Pflichtwert für die Veröffentlichung |
| `pages.<key>.sections` | Geordnete Referenzen auf bekannte Section-Definitionen |
| `sections.<key>.elements` | Benannte editierbare Elemente des Abschnitts |

Technische Schlüssel verwenden `snake_case` und ändern sich nicht bei einer
Labeländerung. Seiten, Sections und Elemente werden durch diese Schlüssel
identifiziert. Inhaltswerte einer Section sind zunächst an die Kombination aus
Seite und Section gebunden. Das Wiederverwenden einer Definition teilt dadurch
nicht automatisch ihre Werte; global geteilte Sections bleiben eine offene Frage.

## Allgemeine Einstellungen und Vererbung

Standardtitel und Favicon sind bereits als festes Allgemein-Feature implementiert;
Details und API stehen in [GENERAL-MEDIA.md](GENERAL-MEDIA.md). Die dynamische
Interpretation dieser Strukturdatei bleibt ein späterer Implementierungsschritt.

Die zusammengesetzten Typen sind Vorschläge: `seo` umfasst beispielsweise Titel,
Beschreibung und Social-Media-Metadaten; `contact` Adresse, Telefon und E-Mail;
`opening_hours` Wochentage mit Zeitintervallen und Geschlossen-Markierung.
Detailfelder und Formate werden vor Implementierung festgelegt.

Vorgeschlagene SEO-Auflösung: ein gesetzter Seitenwert überschreibt den
allgemeinen Wert desselben Feldes. Ohne SEO-Titel gilt der Seitentitel, danach
der Standardtitel. Eine Canonical-URL ist seitenspezifisch und wird nicht
unverändert von einer anderen Seite übernommen. Leere Werte und bewusste
Unterdrückung benötigen eine eindeutige Regel im endgültigen Schema.

Das bearbeitbare Farbschema betrifft das angebundene Website-Frontend.
Das CMS behält das Rot-Weiß-Theme aus [DESIGN.md](DESIGN.md). Dies ist die
vorläufige Abgrenzung; zulässige Farbwerte und Kontrastprüfung sind noch offen.

## Feldtypen und Validierung

Vorgeschlagene erste Typen: `text`, `textarea`, `richtext`, `boolean`, `integer`,
`date`, `select`, `reference`, `image` und `video`, ergänzt um die oben genannten
zusammengesetzten Typen. Jeder Typ erhält festgelegte Speicher- und
Ausgabeformate. `select` benötigt erlaubte Optionen; `reference` benötigt
Zieltypen sowie die Prüfung, ob Ziel und Zugriffsrecht bestehen. Bilder benötigen
Alternativtexte; Uploads gegenüber externen Medienreferenzen sind noch offen.

Unbekannte Schlüssel und Typen, ungültige Grenzen oder widersprüchliche Regeln
führen zu einem Fehler mit Feldpfad. Länge, Wertebereich und Verschachtelung
werden begrenzt. Pflichtfelder müssen zur Veröffentlichung vollständig sein;
Entwürfe dürfen unvollständig, aber nicht typwidrig sein. Die Oberfläche zeigt
dieselben Regeln an, die der Server verbindlich prüft.

## Lebenszyklus einer Änderung

1. Entwickler ändern die Datei und prüfen sie in der Versionsverwaltung.
2. Das CMS liest sie als Kandidat und validiert Format und Semantik.
3. Ein Änderungsplan zeigt neue, geänderte und entfernte Strukturen sowie
   betroffene bestehende Inhalte.
4. Inkompatible Änderungen benötigen eine explizite Inhaltsmigration.
5. Nach erfolgreicher Prüfung wird die neue Revision kontrolliert aktiviert.
6. Der Renderer und die API verwenden anschließend dieselbe aktive Definition.

Fehler lassen die vorherige Revision aktiv. Die Aktivierung muss gegen
gleichzeitige Schreibzugriffe abgesichert werden. Rollbacks sind nur möglich,
wenn Definition und vorhandene Daten kompatibel sind; eine alte Datei allein
stellt gelöschte oder umgewandelte Werte nicht wieder her.

## Grenzen

Keine Strukturänderungen über einen visuellen Baukasten. Kein automatisches
Löschen von Inhalten bei entfernten Definitionen. Keine Geheimnisse, beliebigen
Dateipfade oder ausführbaren Ausdrücke in der Konfiguration. Änderungen an
Gruppenrechten sind administrative Operationen und kein Bestandteil dieses
vorläufigen Inhaltsformats.
