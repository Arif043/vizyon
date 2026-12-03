# Direktes Speichern

## Verhalten

„Speichern“ übernimmt die bearbeiteten Inhalte unmittelbar auf die Website.
Es gibt keinen zusätzlichen Entwurfs- oder Veröffentlichungsschritt. Das gilt
für Seitentitel/SEO, einzelne Abschnitte, Blogbeiträge und Popup-Kampagnen sowie
für Beiträge aus der gemeinsamen [Blog-API](BLOG-API.md). Kampagnen beachten weiterhin ihren UTC-Zeitraum.
Ungespeicherte Eingaben bleiben lokal und werden beim Verlassen geschützt.
Wer Änderungen vor dem Speichern sehen will, nutzt „Vorschau“ neben „Speichern“:
sie rendert die Website mit den ungespeicherten Eingaben nur für die eigene Sitzung
([PREVIEW.md](PREVIEW.md)).

Pflichtfelder werden im gespeicherten Bereich geprüft. Danach werden sämtliche
Uploads optimiert; erst bei Erfolg werden Werte, öffentliche Ausgabe und
Medienreferenzen atomar übernommen. Fehler ändern den bisherigen Stand nicht.
Überschriebene, unreferenzierte Medien werden anschließend vollständig entfernt.

## Bestehende Installationen

Direktes Speichern wurde mit 2.0.0 der bisherigen Serie eingeführt und ist
auch in 1.0.0 der neuen Serie aktiv. Vor dem Wechsel Datenbank,
Website-Konfiguration und das vollständige private `var/` sichern.
Paketquelle und Upgrade-Schritte stehen in [RELEASE.md](RELEASE.md).
Integrationen vor der Umschaltung in einer getrennten Umgebung prüfen.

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
Der ursprüngliche Build vor dem Neustart der Serie ist dem Commit `e9d6654`
zugeordnet.
