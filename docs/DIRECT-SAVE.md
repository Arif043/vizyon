# Direktes Speichern

## Verhalten

„Speichern“ übernimmt die bearbeiteten Inhalte unmittelbar auf die Website.
Es gibt keinen zusätzlichen Entwurfs- oder Veröffentlichungsschritt. Das gilt
für Seitentitel/SEO, einzelne Abschnitte, Blogbeiträge und Popup-Kampagnen sowie
für Beiträge aus der Integrations-API. Kampagnen beachten weiterhin ihren UTC-Zeitraum.
Ungespeicherte Eingaben bleiben lokal und werden beim Verlassen geschützt.
Wer Änderungen vor dem Speichern sehen will, nutzt „Vorschau“ neben „Speichern“:
sie rendert die Website mit den ungespeicherten Eingaben nur für die eigene Sitzung
([PREVIEW.md](PREVIEW.md)).

Pflichtfelder werden im gespeicherten Bereich geprüft. Danach werden sämtliche
Uploads optimiert; erst bei Erfolg werden Werte, öffentliche Ausgabe und
Medienreferenzen atomar übernommen. Fehler ändern den bisherigen Stand nicht.
Überschriebene, unreferenzierte Medien werden anschließend vollständig entfernt.

## Bestehende Installationen

2.0.0 ist wegen des geänderten Save-/Create-Verhaltens eine neue Hauptversion.
Vor dem Wechsel Datenbank, Website-Konfiguration und vollständiges privates
`var/` sichern. Anschließend im neuen Build-Verzeichnis
`composer require vizyon/core:^2.0 --with-all-dependencies` ausführen und die neue
Lockdatei versionieren. Integrationen müssen berücksichtigen, dass Speichern
direkt öffentlich wird. Vor der Umschaltung in einer getrennten Umgebung prüfen.

Es gibt keine automatische Veröffentlichung älterer Entwürfe bei Migration oder
Lesen. Ein Abschnittsspeichern übernimmt nur diesen Abschnitt; Metadatenspeichern
übernimmt nur Titel und SEO. Fremde Sprachvarianten bleiben unverändert.
Bestehende Tabellen und Snapshot-Spalten bleiben kompatibel erhalten; dafür
ist keine neue Schema-Migration nötig. Alte `publish`-/`unpublish`-Endpunkte bleiben
als Sichtbarkeitsaktionen nutzbar. Die Oberfläche nennt sie Anzeigen/Ausblenden
beziehungsweise Aktivieren/Deaktivieren, nicht Entwurf/Veröffentlichen.

Öffentliches HTML verwendet standardmäßig `public, no-cache`: Browser dürfen es
speichern, müssen es vor Wiederverwendung prüfen. Eigene Website-Cache-Header
bleiben Betreiberentscheidungen und müssen gegebenenfalls angepasst werden.
Der veröffentlichte 1.0.0-Tag wird nicht rückwirkend geändert.
