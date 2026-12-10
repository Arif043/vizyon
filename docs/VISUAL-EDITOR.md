# Visuell bearbeiten

„Visuell bearbeiten“ (Seitendetail unter **Inhalt**) öffnet die Seite so, wie die Website
sie zeigt. Beim Überfahren werden bearbeitbare Inhalte rot umrandet und mit Abschnitt und
Feld beschriftet. Ein Klick zeigt rechts nur dieses Feld, mit Abschnitt und Container als Überschrift.
Eingaben erscheinen nach kurzer Pause links als private Vorschau; „Abschnitt speichern“
übernimmt den Abschnitt wie im normalen Abschnittseditor direkt auf die Website
([DIRECT-SAVE.md](DIRECT-SAVE.md)).

## Bedienung

- Nur auf großen Bildschirmen (ab 64rem Breite). Darunter fehlt der Einstieg; ein offener
  Dialog zeigt einen Hinweis.
- Umschalter **Desktop/Mobil** zeigt die Seite in voller Breite oder schmal. Bei „Mobil“
  wählt **Breite** eine Vorgabe (360, 390, 430, 768, 1024 px); der Griff am rechten Rand
  stellt jede Breite ab 320 px ein, auch per Pfeiltasten (10 px), Pos1 und Ende. Der Browser
  merkt sich die Breite. Bearbeiten geht in allen Breiten.
- Rechts stehen alle Abschnitte als Liste; sie öffnet den ganzen Abschnitt. Leere Felder sind auf der Seite nicht sichtbar und
  damit nicht anklickbar; sie werden über den Abschnitt erreicht. Die Liste ist auch der
  Tastaturweg.
- Gespeichert wird je Abschnitt, auch wenn nur ein Feld zu sehen ist. Fehler in anderen
  Feldern blenden den ganzen Abschnitt ein. Wechsel des Abschnitts, „Alle Abschnitte“, „Schließen“ und
  Esc fragen nach, wenn Eingaben ungespeichert sind. Das Neuladen der Verwaltung ebenso.
- Links der Website sind im Rahmen deaktiviert, Formulare senden nicht, Popups und Statistik
  sind aus.
- Benötigt Bearbeitungsrechte für Inhalte und einen Website-Pfad in der Inhaltssprache.

## Wie Felder erkannt werden

Website-Templates brauchen keine Änderung. Erkannt wird alles, was über `$content` gelesen
wird, auch in `container()`/`containers()`:

- **Text, Links, Medien** (`text`, `link`, `image`, `images`, `video`) und **Strings aus
  `value()`** (auch Beschriftung und Adresse eines Links): Im visuellen Rendern hängt an jedem
  Wert eine unsichtbare Markierung aus Unicode-Privatzeichen (Ebene 15). Der `VisualAnnotator`
  parst das fertige HTML mit dem HTML5-Parser von PHP 8.4 (`Dom\HTMLDocument`), entfernt alle
  Markierungen und setzt am anzeigenden Element `data-vizyon-fields="abschnitt:elements.feld"`.
  Text trägt eine Markierung vorne und eine hinten. Zerlegt ein Template ihn in mehrere Elemente
  (etwa ein `<span>` je Wort), bekommt das innerste Element um Anfang und Ende das Attribut, nie
  `<body>`. Fehlt das Ende, weil das Template kürzt, bleibt es beim Element des Anfangs.
- **Zahlen und Datumswerte** (`number`, `date`, Zahlen und `JJJJ-MM-TT` aus `value()`) bleiben
  exakt typisiert und unverändert. `FieldProbe` rendert die Seite je Feld noch einmal mit
  geändertem Wert (Zahl +1 bzw. +1,25, Datum +398 Tage, damit Tag, Monat und Jahr wechseln) und
  markiert die Elemente, deren Text oder Attribute sich ändern, auch bei eigener Formatierung
  wie `number_format()` oder `$dates`. Zufällige Ausgaben (Tokens) werden durch einen
  Vergleichsdurchlauf ausgeschlossen. Höchstens 30 Felder je Seite; ein Feld, das mehr als fünf
  Elemente ändert, gilt als nicht eindeutig.

Der Pfad entspricht dem Steuerelement-Pfad des Abschnittsformulars, Container-Instanzen über
ihre stabile ID. Bearbeitet wird im passenden typisierten Eingabefeld mit dessen Prüfung
(Zahl: Grenzen und Schrittweite, Datum: Datumsauswahl).

Grenzen:

- Allgemeine Inhalte (`generalText()`/`general()`) und alte Arrays (`$sections`) werden nicht
  markiert. Abschnittswerte bleiben über die Abschnittsliste bearbeitbar.
- Werte im `<head>`, in Skripten, Styles, `<title>`, `<option>` und `<textarea>` werden
  bereinigt, aber nicht anklickbar.
- Hängt die Seitenstruktur vom Zahlen- oder Datumswert ab (etwa „nur anzeigen, wenn > 0“),
  ist das Feld nicht auf der Seite anklickbar, nur über die Abschnittsliste.
- Templates, die Strings vergleichen oder kürzen, sehen im visuellen Rendern die Markierung
  mit. Text trägt sie vorne und hinten, Adressen nur hinten, damit Präfixprüfungen von URLs
  funktionieren.
  Öffentliche Seiten und normale Vorschauen enthalten nie Markierungen.

## Ablauf und Sicherheit

1. `GET /admin/visual/{key}?locale=…` (Session) rendert den gespeicherten Stand: die
   veröffentlichte Fassung, bei ausgeblendeter Seite den gespeicherten Bearbeitungsstand
   (`PageState`, gilt auch für normale Seitenvorschauen).
2. Bei Eingaben sendet der Editor dieselbe Anfrage wie „Vorschau“ (`POST /api/v1/admin/preview`,
   Ziel `section`) und lädt `/admin/preview/<token>?visual=1`: annotiert, ohne Banner.
3. Der neue Stand lädt in einem verdeckten zweiten iframe und ersetzt den sichtbaren erst
   fertig geladen, an derselben Scrollposition.

Der Rahmen ist same-origin (wie der Vorschau-Tab), damit neue Dateien als `blob:`-URL ohne
Upload angezeigt werden können. Antworten tragen `Cache-Control: no-store`,
`X-Robots-Tag: noindex, nofollow` und `Referrer-Policy: no-referrer`. Abgemeldete Sitzungen
und API-Tokens erhalten `401`, Gruppen ohne Bearbeitungsrecht `403`.

Tests: `composer test:visual` (`tests/visual-editor.php`), `tests/visual-ui.mjs`.
