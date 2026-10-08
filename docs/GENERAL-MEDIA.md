# Allgemein und Medien

## Website-Einstellungen

Unter „Allgemein“ können Administratoren den Standardtitel und das Favicon
per AJAX speichern. Andere angemeldete Gruppen sehen die Werte schreibgeschützt.
`GET /api/v1/general` liefert `defaultTitle` und `favicon` ohne Anmeldung an das
angebundene Website-Frontend. Es werden keine erfundenen Startwerte gespeichert.

Ein nichtleerer Seitentitel überschreibt den Standardtitel; ein fehlender oder
leerer Seitentitel verwendet ihn als Fallback (`WebsiteSettings::titleFor`).
Das Seitenmodul ist noch nicht implementiert. Das Frontend muss den Titel und
`favicon.faviconUrl` übernehmen; die CMS-AppBar und deren Seitentitel bleiben separat.

`POST /api/v1/admin/general` akzeptiert JSON oder Multipart mit `defaultTitle`
(1–200 Unicode-Zeichen), optional `favicon` und `removeFavicon` (`true`/`false`
für JSON, `1`/`0` für Multipart). Ohne neue Datei bleibt das bisherige Favicon
erhalten. Entfernen und Ersetzen gleichzeitig wird abgewiesen. Alle Mutationen
erfordern Administratorrechte und `X-CSRF-Token`.

## Gemeinsame Medienverarbeitung

Jeder unterstützte Upload läuft durch `MediaService`, auch das Favicon:

- JPEG, PNG und WebP: maximale Eingabe 20 MB / 16 Megapixel; Neukodierung als
  WebP, Qualität 82, maximale Kantenlänge 2560, ohne Hochskalieren. Transparenz
  bleibt erhalten, EXIF-Ausrichtung wird berücksichtigt, Metadaten entfernt.
- Favicon: WebP bis 256 Pixel plus transparentes, zentriertes 32×32-PNG für
  Browserkompatibilität. Das PNG ist eine gezielte Icon-Ausnahme, kein Original.
- MP4, MOV und WebM: maximale Eingabe 100 MB; persistente Hintergrundaufgabe,
  Ausgabe MP4 mit H.264, CRF 28, AAC 128 kbit/s, höchstens 1920×1080 und Faststart.
  Die gesamte Datei wird verarbeitet, nicht abgeschnitten; Zeitlimit 180 Sekunden.

Nutzer sehen nur normale Upload-/Speicherzustände, keine Encoder-Einstellungen.
Bereits stark komprimierte Dateien können durch Neukodierung größer werden;
eine kleinere Bytezahl für jedes Ausgangsmedium ist nicht garantiert.
SVG, ICO, animierte Bilder und weitere Formate werden derzeit nicht angenommen.
Zukünftige Section-/Beitrags-Uploads müssen dieselbe Pipeline verwenden.

## Schnittstellen

| Route | Verhalten |
| --- | --- |
| `POST /api/v1/admin/media` | Multipart `file`: Bild sofort bereit (`201`), Video eingereiht (`202`) |
| `GET /api/v1/admin/media/{id}` | Geschützter Status `queued`, `processing`, `ready` oder `failed` |
| `GET /media/{id}/file` | Nur fertiges WebP oder MP4; Byte-Ranges für Videowiedergabe |
| `GET /media/{id}/icon` | Fertiges Favicon-PNG |

Video-Clients warten auf `ready` und zeigen bis dahin den normalen Uploadstatus.
Bei `failed` bieten sie erneutes Hochladen an; sie veröffentlichen nie das Original.
Aktuell gibt es außerhalb des Favicons noch keinen Medieneditor im Dashboard.

## Betrieb und Sicherheit

PHP-GD mit WebP-Unterstützung, Fileinfo und FFmpeg mit libx264/AAC sind notwendig.
`FFMPEG_BINARY` ist ein absoluter Betreiberpfad. Encoder-Aufrufe verwenden keine
Shell; externe FFmpeg-Protokolle sind deaktiviert. Dateinamen/MIME-Angaben des
Browsers werden nicht vertraut. Originale und Ergebnisse liegen privat unter
`var/media` oder `MEDIA_DIRECTORY`; nur fertige Derivate werden ausgeliefert.
Originale bleiben für Wiederherstellung erhalten; Aufbewahrung, Speicherquoten,
Virenscan und Bereinigung verwaister Dateien sind Betreiberaufgaben.

```sh
composer migrate
composer media:worker
# Einen Auftrag verarbeiten, beispielsweise über einen Scheduler:
php -d memory_limit=256M bin/media-worker.php --once
```

Ein Worker pro gemeinsamem Medienverzeichnis: Eine exklusive Dateisperre
verhindert parallele Worker. Nach Neustart werden unterbrochene Aufträge bis zu
drei Versuchen wieder aufgenommen. Fehler bleiben privat und werden protokolliert.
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
`node --test tests/general-ui.mjs` prüft AJAX-Zustände, Multipart und Eingabeerhalt.

Implementierungsreferenzen: [Slim-Uploads](https://www.slimframework.com/docs/v4/cookbook/uploading-files.html),
[PHP WebP](https://www.php.net/manual/en/function.imagewebp.php),
[FFmpeg](https://ffmpeg.org/ffmpeg.html) und
[FFmpeg-Protokolle](https://ffmpeg.org/ffmpeg-protocols.html).
