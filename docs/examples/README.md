# Config- und Wertebeispiele

`greenpanorama.cms.json` beschreibt Struktur und Editiermöglichkeiten.
Die fünf Start-Leistungen entsprechen dem lokalen Greenpanorama-Katalog:
Baumpflege, Heckenschnitt, Radikalverjüngung, Garten-/Erdarbeiten und Mauerarbeiten.
Zusätzliche Prioritäts-/Datumsfelder illustrieren die Zahl-/Datum-Typen;
sie sind keine Behauptung über vorhandene Greenpanorama-Felder.

`greenpanorama.values.json` beschreibt getrennte, illustrative Werte der Seite
„Leistungen“. Instanz-IDs und Medienreferenzen sind Platzhalter; keine Datei ist
eine aktive Config, ein Datenbank-Import oder eine aktuelle API-Antwort.

Standardtitel, Favicon und allgemeines SEO sind feste CMS-Funktionen und deshalb
nicht Teil der Config. Das Beispiel enthält nur konfiguriertes seitenspezifisches SEO.

Für eine feste, nicht erweiterbare Leistungssammlung gilt beispielsweise:

```json
{
  "repeatable": true,
  "allowAdd": false,
  "allowDelete": false,
  "sortable": false,
  "initialInstances": ["baumpflege", "heckenschnitt"],
  "minInstances": 2,
  "maxInstances": 2
}
```

Der Ausschnitt sind Containeroptionen, keine vollständige Definition.
Mit `sortable: true` wäre dieselbe feste Sammlung umsortierbar. Mit
`allowAdd: true` und höherem maxInstances könnten weitere Leistungen entstehen.
Das verändert niemals die Feldstruktur der Leistung oder anderer Seiten.

Format, Defaults und Validierung: [CONFIGURATION.md](../CONFIGURATION.md).

## Dokumentationsprüfung

Aus dem Repository-Verzeichnis:

```sh
npx --yes --package ajv-cli@5.0.0 ajv validate --spec=draft2020 --strict=false \
  -s docs/schema/cms-config.schema.json -d docs/examples/greenpanorama.cms.json
```

Das ist eine optionale Prüfung des Schemas, kein PHP-Projektpaket und kein
CMS-Befehl. Defaults sind Vertragsregeln; JSON Schema fügt sie nicht selbst ein.
Eindeutige order/path-Werte, Vergleich von min/max, echte Kalenderdaten,
effektive Mindestanzahlen, zulässige Text-Auswahlwerte und Tiefenlimits müssen
zusätzlich semantisch geprüft werden. Der Schema-Test allein aktiviert nichts.
Schema-Grundlage: [JSON Schema 2020-12](https://json-schema.org/draft/2020-12/json-schema-core);
CLI: [AJV-Dokumentation](https://github.com/ajv-validator/ajv-cli).
