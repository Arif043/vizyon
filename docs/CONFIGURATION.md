# Deklarative CMS-Konfiguration

## Zweck und Status

Die IaC-artige Datei beschreibt den gewünschten Zustand der bearbeitbaren
Strukturen. Sie wird versioniert, geprüft und kontrolliert aktiviert. Inhalte
liegen in der Datenbank; ihre Struktur liegt in der Konfiguration.

JSON und der Pfad `config/cms.schema.json` sind Vorschläge. Das folgende Beispiel
ist ein Entwurf des Formats und noch kein implementierter Vertrag.

## Beispiel

```json
{
  "schemaVersion": 1,
  "revision": "2026-10-08.1",
  "contentTypes": {
    "page": {
      "module": "pages",
      "label": "Seite",
      "fields": {
        "title": { "type": "text", "label": "Titel", "required": true, "maxLength": 200 }
      },
      "elements": {
        "hero": {
          "label": "Titelbereich",
          "minItems": 0,
          "maxItems": 1,
          "fields": {
            "headline": { "type": "text", "label": "Überschrift", "required": true },
            "intro": { "type": "textarea", "label": "Einleitung", "required": false }
          }
        }
      }
    },
    "post": {
      "module": "posts",
      "label": "Beitrag",
      "fields": {
        "title": { "type": "text", "label": "Titel", "required": true },
        "body": { "type": "richtext", "label": "Inhalt", "required": true }
      },
      "elements": {}
    }
  }
}
```

Systemfelder wie ID, Slug, Status, Versionsnummer und Zeitstempel verwaltet das
CMS separat. Die Beispielkonfiguration definiert keine Benutzerrechte.

## Begriffe und Regeln

| Schlüssel | Bedeutung |
| --- | --- |
| `schemaVersion` | Version des Dateiformats; nicht unterstützte Versionen werden abgewiesen |
| `revision` | Eindeutige Revision der Strukturdefinition; Aktivierung erfasst zusätzlich deren Hash |
| `contentTypes` | Erlaubte Inhaltstypen mit stabilen technischen Schlüsseln |
| `module` | Zuordnung zu einem bekannten CMS-Modul |
| `fields` | Benannte Felder mit Typ, Label und Validierungsregeln |
| `elements` | Erlaubte strukturierte Elemente innerhalb eines Inhaltstyps |
| `minItems` / `maxItems` | Grenzen für die Anzahl eines Elements |

Technische Schlüssel verwenden `snake_case` und ändern sich nicht bei einer
Labeländerung. Elemente werden im Inhalt als geordnete Liste mit stabiler
Instanz-ID, Typ und Feldwerten gespeichert. Reihenfolge und Anzahl dürfen nur
innerhalb der definierten Grenzen geändert werden.

## Feldtypen und Validierung

Vorgeschlagene erste Typen: `text`, `textarea`, `richtext`, `boolean`, `integer`,
`date`, `select` und `reference`. Jeder Typ erhält festgelegte Speicher- und
Ausgabeformate. `select` benötigt erlaubte Optionen; `reference` benötigt
Zieltypen sowie die Prüfung, ob Ziel und Zugriffsrecht bestehen.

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
