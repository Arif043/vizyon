# Allgemein und Medien

## Website-Einstellungen

Standardtitel, Favicon und allgemeines SEO bleiben feste CMS-Funktionen. Weitere globale Inhalte
werden künftig über `general` definiert; Seiten und Abschnitte über `content`.
Der Zielvertrag steht in [CONFIGURATION.md](CONFIGURATION.md); Beispiele sind
noch keine aktive Config und verändern diese implementierten Funktionen nicht.
Weitere feste Bereiche sind [Social-Media-Profile und Sprache/Darstellung](GENERAL-PREFERENCES.md).

Unter „Allgemein“ können Administratoren den Standardtitel und das Favicon
per AJAX speichern. Andere angemeldete Gruppen sehen die Werte schreibgeschützt.
`GET /api/v1/general` liefert `defaultTitle` und `favicon` ohne Anmeldung an das
angebundene Website-Frontend. Es werden keine erfundenen Startwerte gespeichert.

Websiteweite SEO-Tags werden in einem separaten Dialog bearbeitet und unabhängig
gespeichert; siehe [Websiteweites SEO](GENERAL-SEO.md). Die öffentliche Antwort
enthält dafür zusätzlich `seo` und `headTags`.

Ein nichtleerer Seitentitel überschreibt den Standardtitel; ein fehlender oder
leerer Seitentitel verwendet ihn als Fallback (`WebsiteSettings::titleFor`).
Die verbundene Website erhält Titel und Favicon-Links über `SeoHead` und den
gemeinsamen Head-Baustein `templates/website/seo-head.php`; keine zusätzlichen
manuellen Icon-Tags setzen. API-Frontends übernehmen `headLinks` als escaped
`<link>`-Attribute. Die CMS-AppBar und deren Seitentitel bleiben separat.

`POST /api/v1/admin/general` akzeptiert JSON oder Multipart mit `defaultTitle`
(1–200 Unicode-Zeichen), optional `favicon` und `removeFavicon` (`true`/`false`
für JSON, `1`/`0` für Multipart). Ohne neue Datei bleibt das bisherige Favicon
erhalten. Entfernen und Ersetzen gleichzeitig wird abgewiesen. Alle Mutationen
erfordern Administratorrechte und `X-CSRF-Token`.

Neue Favicons werden zuerst vollständig optimiert. Erst danach werden Titel,
Favicon-Referenz und Medienmetadaten gemeinsam in einer Doctrine-Transaktion
übernommen. Bei Optimierungs- oder Datenbankfehlern bleiben die bisherigen Werte
und Dateien erhalten; neue temporäre Dateien und Derivate werden verworfen.
Ein ersetztes oder entferntes Favicon wird anschließend vollständig gelöscht:
alle PNG-Größen, ICO, Manifest, gegebenenfalls alte WebP-Dateien,
Arbeitsdateien und Datenbankeintrag. Reines Speichern des
Titels löscht keine Medien. Noch referenzierte Medien werden nicht entfernt.

## Gemeinsame Medienverarbeitung

Jeder unterstützte Upload läuft durch `MediaService`, auch das Favicon:

- JPEG, PNG und WebP: maximale Eingabe 20 MB / 16 Megapixel; Neukodierung als
  WebP, Qualität 82, maximale Kantenlänge 2560, ohne Hochskalieren. Transparenz
  bleibt erhalten, EXIF-Ausrichtung wird berücksichtigt, Metadaten entfernt.
- Favicon: quadratisches Bild ab 512×512 Pixeln, maximal 20 MB / 16 Megapixel.
  Verlustfrei neu kodierte PNGs mit 16, 32, 48, 180, 192 und 512 Pixeln,
  ICO mit eingebetteten 16/32/48-PNGs sowie ein Icon-Manifest. Kein WebP.
  Transparenz bleibt erhalten; das Apple-Touch-Icon erhält einen weißen Hintergrund.
  Nichtquadratische Bilder lassen sich vor dem Speichern im Bilddialog zuschneiden.
- MP4, MOV und WebM: maximale Eingabe 100 MB; persistente Hintergrundaufgabe,
  Ausgabe MP4 mit H.264, CRF 28, AAC 128 kbit/s, höchstens 1920×1080 und Faststart.
  Die gesamte Datei wird verarbeitet, nicht abgeschnitten; Zeitlimit 180 Sekunden.

Nutzer sehen nur normale Upload-/Speicherzustände, keine Encoder-Einstellungen.
Eine optionale [Jimp-Bildbearbeitung](IMAGE-EDITOR.md) läuft davor lokal im Browser;
sie ersetzt weder die serverseitige Validierung noch die Optimierung.
Bereits stark komprimierte Dateien können durch Neukodierung größer werden;
eine kleinere Bytezahl für jedes Ausgangsmedium ist nicht garantiert.
SVG, ICO, animierte Bilder und weitere Formate werden derzeit nicht angenommen.
Zukünftige Section-/Beitrags-Uploads müssen dieselbe Pipeline verwenden.

## Schnittstellen

| Route | Verhalten |
| --- | --- |
| `POST /api/v1/admin/media` | Multipart `file`: Bild sofort bereit (`201`), Video eingereiht (`202`) |
| `GET /api/v1/admin/media/{id}` | Geschützter Status `queued`, `processing`, `ready` oder `failed` |
| `GET /media/{id}/file` | Fertiges WebP, MP4 oder bei neuen Favicons 512er-PNG; Byte-Ranges |
| `GET /media/{id}/icon` | Favicon-PNG mit 32×32 Pixeln, auch bei alten Favicons |
| `GET /media/{id}/{icon16,icon48,apple,icon192,icon512}` | PNG-Größen eines neuen Favicon-Sets |
| `GET /media/{id}/ico` | Multi-Resolution-ICO mit `image/vnd.microsoft.icon` |
| `GET /media/{id}/manifest` | `application/manifest+json` mit relativen 192/512-Icon-URLs |

Neue Sets liefern `favicon.faviconSet: true`; `faviconUrl` bleibt die 32er-Vorschau,
`url` liefert die volle 512er-Auflösung zum erneuten Bearbeiten. `headLinks`
enthält ICO, PNG, Apple-Touch-Icon und Manifest. Die ID-basierten URLs wechseln
bei Ersatz und dürfen langfristig unveränderlich gecacht werden; ein Browsercache
kann alte Kopien trotz serverseitiger Löschung noch besitzen.
Das Manifest enthält nur Icons, keine erzwungene App-Installation, Start-URL,
Standalone-Darstellung oder Service-Worker-Konfiguration. Für eine vollständige
PWA verwaltet das Website-Frontend ein eigenes Manifest und ersetzt diesen Link.

Migration `Version20261029090000` ergänzt den Marker mit Standardwert `false`.
Alte Favicons bleiben unverändert erreichbar und erzeugen nur ihren PNG-Link;
ihre Originale sind nicht mehr vorhanden. Ein neuer Upload erzeugt das komplette Set.
Vor Deployment `composer migrate` ausführen; eine Rückmigration entfernt nur den
Marker und stellt keine ursprünglichen Uploads wieder her.

Video-Clients warten auf `ready` und zeigen bis dahin den normalen Uploadstatus.
Bei `failed` bieten sie erneutes Hochladen an; sie veröffentlichen nie das Original.
Ein eingereihter Video-Upload ist nur ein Verarbeitungsauftrag, keine Änderung
an Website-Inhalten. Zukünftige Medieneditoren dürfen bestehende Referenzen erst
nach `ready` ersetzen und müssen anschließend die alte Referenz freigeben.
Konfigurierte Bildfelder und Bilderserien sowie Favicon und SEO-Bilder verwenden
den gemeinsamen Bilddialog und übernehmen Dateien erst beim Formularspeichern.

## Betrieb und Sicherheit

PHP-GD mit WebP-Unterstützung, Fileinfo und FFmpeg mit libx264/AAC sind notwendig.
`FFMPEG_BINARY` ist ein absoluter Betreiberpfad. Encoder-Aufrufe verwenden keine
Shell; externe FFmpeg-Protokolle sind deaktiviert. Dateinamen/MIME-Angaben des
Browsers werden nicht vertraut. Optimierte Ergebnisse liegen privat unter
fest unter `var/media` innerhalb der Installation; nur fertige Derivate werden ausgeliefert.
Es gibt kein Originalarchiv: `.source`-Dateien sind ausschließlich temporäre
Verarbeitungseingaben. Bei Bildern werden sie vor der Datenbankänderung gelöscht,
bei Videos nach der Kodierung und vor `ready`. Bei endgültigen Fehlern werden
Eingaben und Ergebnisse gelöscht; der Status bleibt für die Fehleranzeige erhalten.
Speicherquoten und Virenscan bleiben Betreiberaufgaben.

```sh
composer migrate
composer media:worker
# Einen Auftrag verarbeiten, beispielsweise über einen Scheduler:
php -d memory_limit=256M bin/media-worker.php --once
```

Ein Worker pro gemeinsamem Medienverzeichnis: Eine exklusive Dateisperre
verhindert parallele Worker. Nach Neustart werden unterbrochene Aufträge bis zu
drei Versuchen wieder aufgenommen. Fehler bleiben privat und werden protokolliert.
Ein interner `optimized`-Checkpoint (API: `processing`) erlaubt die Fortsetzung
auch dann, wenn die Eingabe bereits gelöscht wurde. Unterbrochene Encoder-Ausgaben
werden bereinigt. Beim Start entfernt der Worker auch früher archivierte Originale
fertiger oder fehlgeschlagener Aufträge. Temporäre Dateien eines hart abgebrochenen
HTTP-Uploads ohne Datenbankeintrag benötigen weiterhin eine altersbasierte
Betreiberbereinigung; laufende Uploads dürfen dabei nicht entfernt werden.

Löschaufträge erhalten innerhalb der Inhalts-Transaktion den internen Status
`deleting` und werden direkt nach dem Commit ausgeführt. Falls das Dateisystem
die Löschung verhindert, wird der Fehler protokolliert und der Auftrag bleibt
für den Worker erhalten. Dateien werden vor den Metadaten gelöscht, sodass ein
Abbruch wiederholbar bleibt. Datenbank und Dateisystem sind keine gemeinsame
Transaktion; eine fehlgeschlagene Nachbereinigung rollt veröffentlichte Inhalte
nicht zurück. Für neue Medienbeziehungen ist die Referenzprüfung in
`MediaCleanup` zu erweitern.
Produktiv den Worker mit Prozessaufsicht und automatischem Neustart betreiben,
ohne Root-Rechte, mit aktuellem FFmpeg und OS-/Container-Ressourcenlimits.
Mehrere unabhängige Worker-Hosts werden derzeit nicht unterstützt.

`composer start` setzt die PHP-Uploadgrenzen auf 100 MB und POST auf 105 MB,
bei 256 MB PHP-Speicherlimit. Bei PHP-FPM übernimmt `public/.user.ini` diese Werte;
bei Apache und Reverse Proxies entsprechende Servergrenzen konfigurieren.
Ein bereits laufender PHP-Entwicklungsserver muss dafür neu gestartet werden.
Migration `Version20261008210000` ist additiv; Rollback verliert Einstellungen
und Medienmetadaten, löscht aber keine gespeicherten Dateien.

## Prüfung und Referenzen

`composer test:general-media` testet echte Bild-/Video-Konvertierung, Titel-Fallback,
Favicon, Rechte, CSRF, MIME-Spoofing und Byte-Ranges in isolierter Speicherung.
Zusätzlich werden Original-Löschung, Ersatz/Entfernung samt Metadaten,
Referenzschutz, Optimierungsfehler, Transaktions-Rollback und Worker-Recovery geprüft.
Die Favicon-Prüfungen dekodieren alle Größen und ICO-Einträge, prüfen Alpha,
Apple-Hintergrund, Manifest-URLs, Head-Links, Größenvalidierung und alte Icons.
`composer test:favicon-migration` prüft Altbestand, Wiederholung und Rollback.
`node --test tests/general-ui.mjs` prüft AJAX-Zustände, Multipart und Eingabeerhalt.

Implementierungsreferenzen: [Slim-Uploads](https://www.slimframework.com/docs/v4/cookbook/uploading-files.html),
[PHP WebP](https://www.php.net/manual/en/function.imagewebp.php),
[FFmpeg](https://ffmpeg.org/ffmpeg.html) und
[FFmpeg-Protokolle](https://ffmpeg.org/ffmpeg-protocols.html).
