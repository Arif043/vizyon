# Bilder bearbeiten

Bildfelder bieten nach einer Dateiauswahl „Bild bearbeiten“ an. Auch bereits
gespeicherte Bilder lassen sich öffnen. Der gemeinsame Dialog gilt für Favicon,
SEO-Vorschaubild und Logo sowie konfigurierte Bilder und Bilderserien in
Allgemein, Abschnitten und Blog-Feldern.

## Bedienung und Speicherung

Der Dialog folgt einer mobilen Foto-App: Abbrechen und „Fertig“ in der oberen
AppBar, große Bildfläche und eine Werkzeugleiste unten mit **Filter**,
**Anpassen** und **Format**. Filter werden in einem vertikal scrollbaren
Vorschauraster gewählt: drei Spalten mobil, bis zu sechs am Desktop; bei großer
Schrift oder sehr schmalen Werkzeugflächen weniger. Bildvorschau, Filtername und
Stärkeregler bleiben beim Scrollen der Filterauswahl an ihrer Stelle.
Bildkorrekturen zeigen jeweils einen Regler; die acht Korrekturarten werden per
mehrzeiliger, bei Bedarf vertikal scrollbarer Button-Auswahl umgeschaltet.
Mobil ist der Editor vollflächig, am Desktop eine zentrierte Arbeitsfläche.
Das Bild wird in eine begrenzte dunkle Vorschau eingepasst; Toolbar und das
weiße Werkzeugdock liegen getrennt darunter, niemals über einem übergroßen Bild.

- Achtzehn Filteransichten mit echten Bildminiaturen: Original, Clarendon, Gingham,
  Juno, Lark, Ludwig, Valencia, Schwarzweiß, Noir,
  Sepia, Warm, Kühl, Kräftig, Vintage, Soft, Matt, Kino und Negativ.
  Ein Regler bestimmt die Filterstärke. Das ist eine kuratierte Auswahl,
  nicht jede technisch mögliche Jimp-Operation.
- Clarendon (kräftig/kühl), Gingham (matt), Juno (warm/kräftig), Lark (hell/kühl),
  Ludwig (reduzierte Farben/warme Akzente) und Valencia (warm/weich) sind eigene
  Instagram-inspirierte Annäherungen, keine Originalalgorithmen. Die Rezepte liegen
  in `resources/images/social-looks.js`; Miniaturen, Vorschau und Export nutzen
  denselben Verarbeitungspfad. Auch diese Looks unterstützen 0–100 % Stärke.
- Helligkeit, Kontrast, Sättigung, Wärme, Farbton, Schärfe, Weichzeichnen und
  Vignette mit direkter Vorschau einstellen.
- „Vergleichen“ zeigt vorübergehend das unveränderte Farbbild;
  Geometrieänderungen bleiben sichtbar. Während des Vergleichs ist Übernehmen gesperrt.
- Größe ändern; das Seitenverhältnis bleibt auf Wunsch erhalten.
- Ausschnitt im Bild ziehen oder per Tippen positionieren; Freiform, Quadrat,
  4:3 und 16:9. Pfeiltasten verschieben, Umschalt + Pfeiltasten ändern die Größe.
  Zentrieren und aufklappbare Pixelwerte bieten Alternativen zum Ziehen.
  Der Ausschnitt wird zunächst separat angewendet oder verworfen; die Bildübernahme
  bleibt bis dahin gesperrt.
- Um 90° drehen, horizontal oder vertikal spiegeln.
- „Effekte zurücksetzen“ entfernt Filter und Korrekturen; „Zurücksetzen“
  stellt zusätzlich die ursprüngliche Geometrie wieder her.
- „Fertig“ ersetzt ausschließlich die lokale Dateiauswahl. „Abbrechen“ oder
  Escape verwirft die Bearbeitung; gespeicherte Dateien bleiben unverändert.

Erst der bestehende Speicherbutton des Formulars lädt die bearbeitete Datei hoch.
Alternativtexte und stabile Galerie-IDs bleiben erhalten. Ohne Bearbeitung
funktioniert der Upload unverändert. Videos werden nicht im Bilddialog bearbeitet.

Die serverseitige [Medienverarbeitung](GENERAL-MEDIA.md) bleibt maßgeblich:
Validierung, WebP-Konvertierung und Optimierung vor der Inhaltsänderung;
keine Archivierung von Originalen und Bereinigung ersetzter, unreferenzierter Medien.

## Technik und Grenzen

[Jimp](https://jimp-dev.github.io/jimp/guides/custom-jimp/) 1.6.1 wird lokal mit
Core sowie Color-, Blur-, Crop-, Resize-, Rotate- und Flip-Plugins gebündelt. Ein erst beim Öffnen
gestarteter Web Worker hält die Oberfläche bedienbar. Browser-Codecs dekodieren
PNG/JPEG/WebP einschließlich Ausrichtung; Jimp verarbeitet die Pixel. Der lokale
Export ist PNG, damit Transparenz erhalten bleibt und vor der serverseitigen
WebP-Konvertierung keine weitere verlustbehaftete Kodierung erfolgt.
Filter und Korrekturen werden stets auf einer unveränderten geometrischen Basis
berechnet, nicht kumulativ eingebrannt. Reglerbewegungen werden zusammengefasst;
der zuletzt gewählte Wert wird auch während laufender Verarbeitung nachgeführt.
Die Vorschau nutzt maximal 1200 Pixel, der Export dieselben Effekte in voller
Auflösung. „Fertig“ wartet auf ausstehende Vorschauänderungen.
Die Blur-Arbeitsfläche ist auf 1200 Pixel begrenzt und wird für den Export
wieder auf die Zielgröße gebracht; dadurch bleiben Jimp-interne Hilfsarrays
auch bei großen Bildern begrenzt. Schärfe und Vignette arbeiten auf dem Zielraster.

Die lokale Bearbeitung akzeptiert maximal 20 MB, 12 Megapixel und 8192 Pixel
je Kante. Header werden vor dem Dekodieren geprüft; der Server validiert erneut.
Die Vorschau wird auf höchstens 1200 Pixel begrenzt, nicht das bearbeitete Bild.
Moderne Browser mit Module-Worker, OffscreenCanvas und createImageBitmap werden
benötigt. Fehler und Zeitüberschreitungen bieten Wiederholen; Abbrechen beendet
den Worker und gibt Speicher frei. Es gibt weder CDN-Zugriffe noch Bildübertragung
an Drittanbieter. Die normalen Uploads benötigen den Bildeditor nicht.

## Entwicklung und Prüfung

Ab 2.3.0 erzwingt ein versionierter npm-Override Zod **4.6.7** für die
Jimp-Abhängigkeiten. Er behebt [GHSA-mrhx-c7xc-m3w5](https://github.com/advisories/GHSA-mrhx-c7xc-m3w5)
ohne Jimp-Downgrade oder Audit-Ausnahme. Es wird der reguläre v4-Einstiegspunkt
verwendet, nicht die enthaltene v3-Kompatibilitätsversion. Die verwendeten
Jimp-Plugins sind gegen v4 getestet; bei einem Jimp-/Zod-Update diese bewusste
Abweichung von Jimps ursprünglichem v3-Versionsbereich erneut prüfen.
`tests/image-validation.mjs` prüft die Lockdatei, den gebündelten Versionshinweis
und den frühen Abbruch übergroßer begrenzter Arrays. Pixeltests prüfen sämtliche
Looks sowie Crop, Resize, Rotate und Flip. Nach Dependency-Änderungen den Worker
neu bauen und die Browser-Fixture ausführen; nur die Lockdatei zu ändern genügt nicht.

Node.js ab Version 20 wird ausschließlich zum Bauen und Testen benötigt:

```sh
npm ci
npm run build:images
npm test
composer assets --working-dir=example
node tests/browser/image-editor-server.mjs
```

Die letzte Ausgabe nennt eine lokale Testadresse. Dort „Tests starten“ anklicken:
echter Worker, drei Formate, alle Werkzeuge, Fehler/Abbrechen sowie Favicon-,
SEO- und Galerie-Anbindung. Die Fixture verwendet nur Speicher-Mocks, keine DB.
Der gebaute Worker samt Lizenzhinweisen unter `public/assets/vendor/jimp/` wird
versioniert und mit den Core-Assets ausgeliefert; der PHP-Webspace benötigt kein Node.js.
