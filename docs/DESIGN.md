# Designsystem – Rot & Weiß

## Gestaltungsziel

Nach erfolgreicher Anmeldung öffnet sich direkt das Dashboard, sofern die
Website bereits eingerichtet ist. Die Erstregistrierung hat zwei Schritte:
Administratorkonto mit optionalem Tabellenpräfix, danach Standardsprache,
Zeitzone, Datums- und Uhrzeitformat. Ein kompakter Schrittindikator kennzeichnet
den Fortschritt. Der zweite Schritt ersetzt das Kontenformular mit dezenter
Slide-/Opacity-Animation; bei reduzierter Bewegung entfällt sie. Auswahlwerte
kommen vom Server, alle vier Felder sind Pflicht. Die Überschrift erhält Fokus,
Fehler stehen an den Feldern und in einer fokussierbaren Übersicht. Laden,
fehlende Auswahlwerte, Fehler mit Wiederholung und Erfolg sind eigene Zustände.
Fehler erhalten die Auswahl und wiederholen niemals die Kontoanlage. Erst nach
Speichern samt Routing-Veröffentlichung öffnet sich das Dashboard. Ein Reload
oder erneutes Anmelden setzt eine noch fehlende Website-Sprache im zweiten
Schritt fort. Weitere Sprachen bleiben unter „Allgemein“ konfigurierbar.
Bereits angemeldete Nutzer werden von der Anmeldeseite entsprechend weitergeleitet.
Eine Benutzeranlage durch Administratoren wechselt nicht die aktive Identität.
Nach erfolgreicher Abmeldung öffnet sich direkt die Anmeldung, ohne Zwischenseite.
Dasselbe gilt bei einer erkannten abgelaufenen oder widerrufenen Sitzung:
Ein HTTP-401 aus jedem Dashboard-Bereich oder eine anonyme Sitzungsantwort führt
direkt zu `/admin/login` (mit Installations-Basispfad). Dialoge, sensible Werte
und lokale Änderungen werden verworfen; keine Rückfrage blockiert die Anmeldung.
Berechtigungs-, Validierungs- und Verbindungsfehler lösen keine Weiterleitung aus.
Nur die Erstregistrierung zeigt ein optionales Tabellenpräfix-Feld mit Beispiel
und verknüpftem Feldfehler. Das Feld startet leer und editierbar, ohne Vorgabe
aus der `.env`. Erst ein bereits gespeicherter Installationspräfix ist gesperrt;
Anmeldung und spätere Benutzeranlage enthalten diese Installationsauswahl nicht.

„Allgemein“ zeigt robots.txt als kompakte Einstellungszeile mit eingeschobener Seite.
Der Dialog verwendet sichtbare Labels, verknüpfte Feldfehler, Ladezustand und
Snackbar; Speichern wirkt sofort. Eine leere Datei und die Standardvorlage
werden ausdrücklich erklärt. Schließen erhält lokale Änderungen.

„Allgemein“ zeigt daneben llms.txt als Einstellungszeile mit Markdown-Textarea,
Leerzustand und Link zur veröffentlichten Datei. Speichern eines leeren
Felds blendet die Datei aus.

Vizyon verwendet ein klares, helles Rot-Weiß-Theme. Weiß dominiert die Flächen;
Rot kennzeichnet primäre Aktionen, aktive Navigation und ausgewählte Elemente.
Dunkle Schrift und großzügige Abstände sorgen für gute Lesbarkeit;
Komponenten verwenden einheitliche Formen und zurückhaltende Dekoration.

Alle Bereiche teilen eine Hauptspalte (`--container-max`, linksbündig neben der
Navigation). Einspaltige Bereiche wie „Allgemein“ begrenzen sich auf
`--column-max`; Formulare innerhalb von Detailansichten auf `--dialog-max`.
Bestätigungen und Link-Eingaben verwenden einen gemeinsamen gestalteten HTML-
Dialog statt `window.alert`, `window.confirm` oder `window.prompt`. Abbrechen
und Escape erhalten Eingaben; bei Bestätigungen liegt der Anfangsfokus auf
Abbrechen. Der Dialog hält den Fokus und gibt ihn anschließend zurück.
Parallel angeforderte Entscheidungen werden abgewiesen. Die Navigation wartet
auf die Entscheidung, bevor sie lokale Entwürfe verwirft. Nur der Schutz beim
Schließen/Neuladen des Browser-Tabs nutzt weiterhin den vom Browser vorgegebenen
`beforeunload`-Hinweis; dort sind eigene Dialoge technisch nicht möglich.

Die CMS-Oberfläche ist eine Arbeitsfläche mit Seitenleiste. Ab 64rem steht die
AppBar (`.cms-appbar`) als feste Spalte (`--sidebar-width`) links auf der zweiten
Neutralfläche `--color-sidebar`: oben die Vizyon-SVG-Wortmarke mit „CMS“-Caption
und Core-Version als Startseitenlink, darunter die Bereiche mit je einem
Lucide-Linien-Symbol (1,75 px Strich, `--icon-size`), dann bei mehreren
Website-Sprachen der Inhaltssprachwähler. Unten folgen „Website ansehen“ (neuer
Tab), Initialen-Avatar mit Name und Gruppe sowie „Passwort ändern“ und
„Abmelden“ als ruhige Buttons (`.button-quiet`). Die Core-Version kommt
serverseitig aus `VERSION`; der Startseitenlink nennt sie im zugänglichen Namen.
Der aktive Bereich erhält eine rote Tönung (`--color-primary-soft`) und rote
Schrift, keinen seitlichen Balken. Seitentitel sind kompakt (`--font-size-h2`).

Unter 64rem wird die AppBar zur kompakten Kopfzeile: Wortmarke links, rechts ein
Menü-Button mit dem aktiven Bereich. Er öffnet dieselbe Navigation samt
Sprachwähler und Konto als Schublade unter der Kopfzeile. Sie ist bei geringer
Höhe separat scrollbar und schließt bei Auswahl, Escape, Außenklick oder
Verlassen per Tastatur. Escape gibt den Fokus zum Auslöser zurück; ein
Größenwechsel lässt keinen Fokus in ausgeblendeten Bedienelementen zurück.
Keine Werbetexte, Hero-Banner, dekorativen Karten oder Slogan-Footer.

„Inhalt“, „Popups“ und „Benutzer und Gruppen“ sind Liste/Detail-Ansichten
(`.split`, `panes.css`). Ab 80rem stehen Liste (`--list-pane-width`, sticky und
separat scrollbar) und Detail nebeneinander; das gewählte Listenelement trägt
`aria-current` und die rote Tönung. Ohne Auswahl zeigt die Detailspalte einen
gestrichelten Hinweis; „Benutzer und Gruppen“ wählt dann den ersten Benutzer.
Darunter ist jeweils nur eine Spalte sichtbar (`data-view`): Detailansichten
führen über Breadcrumb („Seiten / Seite / Abschnitt“) bzw. „Alle Kampagnen“ und
„Alle Benutzer“ zurück. Die Liste wird für Detail-Deep-Links separat geladen;
schlägt das fehl, bleibt die Detailansicht nutzbar.

„Allgemein“ bündelt die Einstellungszeilen in einem umrandeten Panel; deren
Aktionen sind neutrale Kontur-Buttons, die bei Hover rot werden. „Weitere
Website-Inhalte“ steht als eigenes Panel darunter. Einstellungszeilen sind
Navigationszellen: Die ganze Zeile ist ein Link (`.settings-row-link`) mit Titel,
Beschreibung oder aktuellem Wert und einem Pfeil rechts; Strg/Cmd-Klick öffnet die
Unterseite im neuen Tab. Buttons bleiben Aktionen vorbehalten (z. B. „Anzeigen“
auf der Sichtbarkeitsseite). Die Einstellungen öffnen im
iOS-Stil als eingeschobene Seite statt als Modal (`settings-pager.js`): Die Zeilen
weichen, oben führt „‹ Allgemein“ zurück, darunter steht der Seitentitel groß.
Jede Seite hat eine eigene URL (`#general/general|seo|social|presentation|robots|llms`);
Browser-Zurück, Escape und „‹ Allgemein“ schließen sie, Entwürfe bleiben erhalten,
der Fokus kehrt zur auslösenden Zeile zurück. „Speichern“ bleibt unten sichtbar.
Sichtbarkeit, Seitentitel und Seiten-SEO einer Inhaltsseite folgen demselben Muster
(`#content/<seite>/visibility|title|seo`, zurück mit „‹ <Seitenname>“). Kurze Aufgaben
(Benutzer anlegen, Passwort, API-Zugänge, Bestätigungen) und der Bildeditor
bleiben Modale.

Die AppBar zeigt nur erlaubte Bereiche: Administratoren sehen alle Bereiche,
Redakteure und Moderatoren nur „Inhalt“ mit Blog-Themen. Ungültige Verwaltungs-
Deep-Links führen für diese Gruppen zu „Inhalt“. Redakteure sehen den Beitragseditor;
Moderatoren öffnen aus der Beitragsliste direkt die Kommentarmoderation, ohne
Editor oder Einstellungen zur Kommentarannahme. Seitenfelder und Abschnitte
bleiben außerhalb der Administratorgruppe verborgen; APIs prüfen Rechte separat.

„Inhalt“ verwendet eine schlichte, durchsuchbare Seitenliste und eine eigene
Detailansicht. Die Sichtbarkeitszeile zeigt den Status kurz und öffnet eine eigene
Seite mit Erklärung und „Anzeigen“ beziehungsweise „Ausblenden“ in der Fußleiste. Speichern übernimmt Änderungen sofort;
es gibt keinen getrennten Entwurfs-/Veröffentlichungsschritt. Ungespeicherte Eingaben
bleiben lokal. Ladezustand,
Versionskonflikt mit Neuladen, verlinkte Abschnittsfehler und Snackbar entsprechen
dem Beitragsablauf. Die Freigabe gilt für die vollständige Seite und eine Sprache.
Die Detailansicht enthält einen Zurücklink. Titel-/SEO-Felder nutzen sichtbare Labels,
verknüpfte Feldfehler und eine fokussierbare Fehlerzusammenfassung. Sichtbarkeit
und Nur-Lesen-Zustand werden textlich erklärt. Abschnittszeilen sind als ganze
Zeile per Link bedienbar und öffnen eine eigene Ansicht mit Elementübersicht.
Breadcrumb und Zurücklinks erhalten den Seitenkontext; der Fokus folgt der
Abschnittsüberschrift. Abschnittselemente erzeugen native Eingabemasken mit
sichtbaren Labels, Hilfen und Feldfehlern. Rekursive Container verwenden
beschriftete Feldgruppen; erlaubte Instanzaktionen haben Tastaturbuttons.
Nicht wiederholbare Container haben genau einen Rahmen mit einer Überschrift;
ihre Felder erscheinen direkt darin, ohne zusätzlichen Instanzrahmen.
Sortierbare Container und Bilderserien verwenden kompakte Auf-/Ab-Pfeile mit
kontextbezogenen zugänglichen Namen, Tooltips und mindestens 48-Pixel-Klickflächen.
Auf Geräten mit Maus ergänzt ein eigener Ziehgriff Drag-and-drop; Eingabefelder
sind keine Ziehflächen. Eine rote Einfügelinie markiert davor/danach. Verschieben
bleibt auf dieselbe Liste beschränkt, auch bei verschachtelten Containern.
Pfeilbuttons und die Pfeiltasten am Ziehgriff bleiben gleichwertige Alternativen;
Fokus und Statusmeldung folgen dem verschobenen Eintrag. Erst Speichern übernimmt
die neue Reihenfolge. Nur-Lesen- und Speicherzustände sperren auch das Ziehen.
Ein Hinweis erklärt die sofortige Wirkung von „Speichern“. „Abschnitt speichern“
übernimmt nur den gewählten Abschnitt und dessen Medien direkt auf die Website;
andere bisher nicht freigegebene Altwerte bleiben unberührt. Pflichtfelder gelten
beim Speichern für den bearbeiteten Bereich. Dateiauswahl allein löst keinen Upload
aus. Verarbeitung bleibt transparent hinter dem normalen Speicherstatus.
Feldfehler und verlinkte Zusammenfassung erhalten alle Eingaben; Konflikte
bieten bewusstes Neuladen an. Nur-Lesen-Masken sind deaktiviert.
Seitentitel und SEO erscheinen als einheitliche, vollbreite Einstellungszeilen:
Überschrift und Zusammenfassung links, sekundärer Dialog-Button rechts, mobil
mit Umbruch. Abstände und Trennlinien sind identisch. Die nativen Dialoge
verwenden dieselben responsiven Tokens, erhalten ungespeicherte Eingaben beim
Schließen und sperren Schließen/Escape während des Speicherns. Lade-, Fehler-
und Erfolgsmeldungen stehen immer im aktiven Editor. Titel und Seiten-SEO
werden weiterhin gemeinsam gespeichert und unmittelbar wirksam.

Diese Datei ist die verbindliche Grundlage für neue Oberflächen.
Speicherbare Dialoge bündeln ihre Aktionen am Ende: „Schließen“ links und
„Speichern“ beziehungsweise die Erstellaktion rechts, gleich breit und auch
mobil nebeneinander. Die Aktionszeile bleibt außerhalb ausblendbarer Formulare
erreichbar; externe Submit-Buttons sind ihrem Formular ausdrücklich zugeordnet.
Laden und Speichern sperren die jeweilige Speicheraktion, Speichern zusätzlich
das Schließen. Beim Öffnen erhält die Dialogüberschrift den Fokus, damit die
Ansicht nicht zur unteren Schließen-Aktion springt.

Die folgenden Tokens werden bei der Frontend-Implementierung zentral in
`resources/css/theme.css` definiert und durch Lightning CSS nach
`public/assets/css/theme.css` gebaut. Keine Inline-Styles oder individuellen
Farb-, Schriftgrößen- und Abstandswerte in Komponenten verwenden.

## Zentrale Tokens

```css
:root {
    /* Farben */
    --color-primary: #b91c1c;
    --color-primary-hover: #991b1b;
    --color-primary-active: #7f1d1d;
    --color-on-primary: #ffffff;
    --color-background: #ffffff;
    --color-surface: #ffffff;
    --color-surface-muted: #f9fafb;
    --color-sidebar: #f8f6f6;
    --color-hover: #f1efef;
    --color-primary-soft: #fef2f2;
    --color-text: #18181b;
    --color-text-muted: #52525b;
    --color-border: #e4e4e7;
    --color-control-border: #71717a;
    --color-focus: #991b1b;
    --color-error: #991b1b;
    --color-error-surface: #fef2f2;
    --color-success: #166534;
    --color-success-surface: #f0fdf4;
    --color-warning: #854d0e;
    --color-warning-surface: #fefce8;
    --color-disabled-surface: #e4e4e7;
    --color-disabled-text: #52525b;
    --color-editor-canvas: #181a1f;
    --color-editor-ink: #e4e4e7;
    --color-editor-control: #292c33;
    --editor-max: 64rem;

    /* Typografie */
    --font-body: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
    --font-mono: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    --font-size-small: 0.875rem;
    --font-size-body: 1rem;
    --font-size-lead: 1.125rem;
    --font-size-h3: 1.25rem;
    --font-size-h2: 1.5rem;
    --font-size-h1: clamp(2rem, 5vw, 3rem);
    --font-weight-normal: 400;
    --font-weight-medium: 500;
    --font-weight-bold: 700;
    --line-height-body: 1.6;
    --line-height-heading: 1.2;

    /* Abstände */
    --space-0: 0;
    --space-1: 0.25rem;
    --space-2: 0.5rem;
    --space-3: 0.75rem;
    --space-4: 1rem;
    --space-6: 1.5rem;
    --space-8: 2rem;
    --space-12: 3rem;
    --space-16: 4rem;

    /* Formen, Layout und Bewegung */
    --radius-control: 0.5rem;
    --radius-card: 0.75rem;
    --border-width: 1px;
    --focus-width: 3px;
    --focus-offset: 3px;
    --touch-target: 3rem;
    --container-max: 75rem;
    --sidebar-width: 17rem;
    --list-pane-width: 20rem;
    --column-max: 60rem;
    --avatar-size: 2.5rem;
    --icon-size: 1.25rem;
    --radius-full: 999px;
    --text-max: 65ch;
    --auth-content-max: 30rem;
    --settings-action-width: 13rem;
    --shadow-card: 0 2px 8px rgb(24 24 27 / 6%);
    --shadow-popover: 0 12px 32px rgb(24 24 27 / 14%);
    --color-overlay: rgb(24 24 27 / 40%);
    --dialog-max: 44rem;
    --duration-fast: 150ms;
    --duration-normal: 200ms;
    --duration-loading: 1000ms;
    --delay-loading: 1000ms;
    --ease-standard: ease-out;
}
```

## Farben und Typografie

- Primäre Buttons: `--color-primary` mit `--color-on-primary`.
- Links: Primärrot und Unterstreichung; aktive Navigation zusätzlich durch Form
  oder Markierung kenntlich machen.
- Fließtext: `--color-text`, mindestens `--font-size-body`. Sekundäre Texte:
  `--color-text-muted`. Kleine Schrift nur für ergänzende Informationen.
- Überschriften: gleiche Schriftfamilie, Gewicht `--font-weight-bold`.
- Fehler, Erfolg und Warnung immer mit verständlichem Text ausgeben. Grün und
  Gelb sind ausschließlich semantische Statusfarben; das Haupttheme bleibt Rot-Weiß.
- Textkontrast mindestens 4,5:1, für große Schrift mindestens 3:1. Weiß auf dem
  Primärrot erreicht etwa 6,5:1. Relevante Bedienkonturen mindestens 3:1;
  `--color-border` dient nur zur dekorativen Trennung.

## Layout und Responsivität

Mobile zuerst entwickeln. Jede Seite enthält den Viewport-Meta-Tag.
Seitenabstände betragen `--space-4`, ab Tablet `--space-6`, ab Desktop
`--space-8`. Der Inhaltscontainer steht neben der Seitenleiste und ist durch `--container-max`
begrenzt; Fließtext durch `--text-max`.

Media Queries verwenden `min-width: 48rem` für Tablet und `min-width: 64rem`
für Desktop; Liste/Detail-Ansichten zusätzlich `min-width: 80rem` für zwei Spalten. CSS-Variablen sind in Media-Query-Bedingungen nicht verwendbar;
diese Werte bleiben zentral in den Layout-Dateien.
Flexbox und Grid passen Inhalte fluid an. Flex-/Grid-Kinder erhalten bei Bedarf
`min-width: 0`, Bilder `max-width: 100%` und Texte `overflow-wrap: anywhere`.
Keine horizontale Seitenüberläufe. Breite Tabellen erhalten einen eigenen
beschrifteten, per Tastatur bedienbaren Scrollbereich.

## Komponenten

- **Buttons:** mindestens 48 × 48 CSS-Pixel, Abstand `--space-2` zwischen
  benachbarten Zielen. Primäraktion rot; sekundäre Aktion weiß mit roter Schrift
  und roter Kontur. Hover und Aktiv verwenden die jeweiligen Farbtokens.
- **Formulare:** sichtbare, verknüpfte Labels oberhalb der Felder. Eingaben
  mindestens `--touch-target` hoch; Innenabstände aus der Abstandsskala.
  Fehler am Feld mit `aria-describedby` und `aria-invalid` verbinden.
  Felder, die `<head>`-Tags erzeugen (Titel, Favicon, SEO, JSON-LD, Profile, Sprachen),
  tragen neben dem Label, in Checkbox-Gruppen in der Legend, ein
  Info-Icon (`tag-info.js`, Toggletip mit `aria-expanded`): Es klappt eine Liste
  der erzeugten Tags in Monospace auf, gefüllt mit dem aktuellen Feldwert und so
  maskiert, wie die Website ihn ausgibt (Attribut, `<title>`-Text, JSON-LD); der Wert
  aktualisiert sich beim Tippen. Bedingungen (Startseite, WEBSITE_ORIGIN) stehen gedämpft darunter.
  Leere Felder werden als leer benannt. Escape schließt nur das Panel. Die
  Zuordnung (`head-tags.js`) spiegelt `SeoHead::build()` und `FaviconSet::links()`; `tests/tag-info.mjs` gleicht sie mit
  `SeoHead.php` und `SeoSettings.php` ab.
- **Elementformulare (Abschnitte, Beiträge, Popups, allgemeine Inhalte):** Abschnitts-
  und Beitragseditor nutzen die volle Spalte (`data-view="focus"`, keine Seitenliste).
  Nur die äußerste Gruppe ist ein Kasten; verschachtelte Gruppen sind Zwischenüberschriften.
  Wiederholbare Einträge sind `details` mit Zusammenfassung (Label + erstes Textfeld),
  eingeklappt ab zwei Einträgen, neue und fehlerhafte Einträge öffnen sich. Sortieren
  und Entfernen liegen als ruhige Icon-Aktionen neben der Zusammenfassung, auch eingeklappt
  erreichbar. Pflichtfelder tragen „· Pflichtfeld“ am Label (`aria-required`) statt eines
  Hinweises. Bild auswählen/bearbeiten/entfernen stehen in einer `media-actions`-Zeile;
  die Vorschau ersetzt den Status „Gespeichertes Bild vorhanden“.
- **Status-Chips:** Pille mit Punkt (`.campaign-state`, `data-status`): Aktiv in
  `--color-success`, Geplant in `--color-warning`, Neu in Primärrot, sonst gedämpft.
  Text bleibt immer sichtbar, Farbe ist nur Zusatz.
- **Lange Editoren (Popups):** Abschnitte mit Überschrift und Trennlinie statt Kästen;
  Aktionsleiste `position: sticky` am unteren Rand, Löschen rechts als ruhige rote Textaktion.
- **Vorschau:** Sekundär-Button „Vorschau“ direkt neben „Speichern“, gleiche
  Sichtbarkeit. Darunter ein Status (`.preview-status`, `role="status"`, bei Fehlern
  `alert`) für Laden, Erfolg und Fehler; Wiederholen per erneutem Klick. Auf der
  Website markiert ein rotes, klebendes Banner (`preview.css`, eigene Token-Kopie)
  die Seite als „Vorschau – nicht veröffentlicht“.
- **Karten:** weiße Fläche, `--radius-card`, dezente Kontur, Innenabstand
  `--space-6`. Schatten nur bei notwendiger visueller Abhebung.
- **Navigation:** semantisches `nav`, aktive Seite mit `aria-current="page"`.
  Mobile Menüs über einen Button mit `aria-expanded` und `aria-controls` öffnen.
- **Dialoge:** zugänglicher Name, Fokus beim Öffnen hineinsetzen, innerhalb
  halten und beim Schließen zurückgeben. Escape schließt abbrechbare Dialoge.

## Asynchrone Zustände

Abgeschlossene Schreibaktionen melden Erfolg zusätzlich über eine zentrale
Snackbar: Speichern, Veröffentlichen/Zurückziehen, Löschen, Benutzerverwaltung,
API-Zugänge und Kommentarmoderation. Normales Laden erzeugt keine Snackbar.
Es erscheint jeweils eine Meldung, maximal drei weitere warten; identische
Meldungen werden während ihrer Anzeige nicht mehrfach eingereiht.
Die neutrale dunkle Fläche verwendet Theme-Tokens, steht mobil mit Safe-Area-
Abstand unten und ab Tablet unten rechts. Text darf umbrechen; der Schließen-
Button hat mindestens 48 Pixel. Nach drei Sekunden beginnt das Ausblenden, bei
Hover, Tastaturfokus oder verstecktem Browser-Tab pausiert die Restzeit.
Einblenden kombiniert Opazität und ein dezentes Hochgleiten mit Skalierung;
Ausblenden verwendet dieselben Eigenschaften und den kürzeren Bewegungstoken.
Die nächste Meldung wartet auf das Ende der Ausblendung. Bei reduzierter
Bewegung entfallen Übergänge; Abmeldung entfernt Meldungen sofort und bricht
laufende Animationen ab.
Snackbars stehlen keinen Fokus, werden höflich vorgelesen und bleiben auch in
nativen Dialogen bedienbar. Schließen per Tastatur gibt den Fokus zurück.
Erfolgstexte im Formular bleiben als dauerhafte Referenz sichtbar, werden aber
nicht zusätzlich als Live-Meldung angekündigt. Fehler mit Wiederholen und
Feldvalidierung bleiben unmittelbar im Formular, niemals nur in einer Snackbar.
Abmeldung und Verlassen des Dashboards entfernen Meldungen und Timer; vor
erfolgreicher Anmeldung werden keine Aktionsmeldungen angezeigt.

„Termine“ hat vier Tabs (Linkleiste mit `aria-current`, mobil waagerecht
scrollbar). Buchungen ist der Standard-Tab: Umschalter Liste/Woche/Monat
(Segmentgruppe mit `aria-pressed`), Filter (Zeitraum, Terminart,
Status) über einer Liste je Tag, im Detail Fakten als Definitionsliste, Aktionen
und interne Notiz; fehlt SMTP oder `WEBSITE_ORIGIN`, steht eine
Warnung über der Liste. Woche und Monat ersetzen die Liste, blättern mit
Zurück/Heute/Weiter und nutzen ab 80rem die volle Breite (`data-view="calendar"`).
Die Breite des Kalenders selbst entscheidet (Container Query, er steht im
Listenbereich): Die Woche zeigt sieben Tage untereinander und erst ab 52rem
Kalenderbreite als sieben Spalten; leere Tage sagen „Keine Buchungen“. Der Monat
ist ein Raster mit sieben Spalten; jeder Tag ist ein 48-Pixel-Button mit der Zahl
bestätigter Buchungen und öffnet seine Liste, ab 52rem Kalenderbreite stehen bis
zu drei Einträge darunter. Einträge sind rot getönte Chips mit
Uhrzeit und Name, Abgesagtes ist gedämpft und durchgestrichen, heute trägt
`aria-current="date"` und einen roten Rand. „Termin absagen“ klappt ein Feld für
eine optionale Begründung auf (`aria-expanded`), erst „Absage senden“ fragt
nach. Wochenplan: sieben Tage als Zeilen (Name links, ab 48rem; mobil
untereinander), je Slot „09:00–09:45 · Terminart“ mit der ruhigen Aktion „Löschen“,
leere Tage sagen „Keine Slots“. Darunter die Formulare „Slot hinzufügen“
(Wochentag, Beginn, Terminart) und „Tag oder Slot sperren“ (Datum, ganzer Tag oder
ein Slot dieses Wochentags, Notiz) mit der Liste der Sperren und „Freigeben“.
Terminarten sind Liste/Detail-Ansichten mit den Klassen der Popups (`campaign-*`),
die Liste nennt die Zahl der Slots. Einstellungen: Benachrichtigungsadresse und vier
Zahlenfelder mit Einheit und Erklärung, darunter Absender und Versand nur zur
Ansicht, darunter das Kalender-Abo: erklärender
Hinweis, die geheime Adresse als schreibgeschütztes Feld, „Adresse kopieren“ als
Hauptaktion, „Neue Adresse erstellen“ und „Abo beenden“ erst nach Bestätigung. Fehlt
`WEBSITE_ORIGIN`, steht ein Hinweis da und „Adresse erstellen“ ist gesperrt.

Das Buchungs-Widget der Website (`appointment-booking.css`) nutzt die Variablen aus
`theme.css`: drei nummerierte Schritte als Fieldsets, Terminarten und Uhrzeiten als
große Auswahlfelder (mindestens 48 Pixel), Uhrzeiten mobil im Raster ab 6rem. Das
Bot-Feld ist visuell versteckt und `aria-hidden`; Fehler stehen am Feld und als
Linkliste im Fehlerbereich.

„Popups“ zeigt eine schlichte Kampagnenliste mit Zustand und Zielseiten, eine
Anlegen-Aktion und eigene Detailnavigation. Kein zusätzlicher Marketing-Dashboard.
Kampagnenname, Vorlage, Zielseiten, UTC-Zeitraum, Priorität und Verzögerung sind
sichtbar beschriftet; die konfigurierten Inhalte nutzen die vorhandenen Elementmasken.
Beginn und Ende stehen ab Tablet nebeneinander, mobil untereinander. Speichern
aktiviert die Kampagne für den eingestellten Zeitraum und aktualisiert Inhalt und
Zielseiten sofort. Zustände sind Deaktiviert, Geplant, Aktiv und Abgelaufen.
Aktivieren, Deaktivieren und Löschen verlangen Bestätigung.
Laden, Fehler mit Wiederholung/gezieltem Neuladen, leere Listen und Erfolg sind
eigene DOM-Zustände. Feldfehler stehen am Feld und in einer verlinkten Übersicht.
Navigation, Sprachwechsel und Abmeldung schützen ungespeicherte Änderungen.
Der optionale Website-Baustein verwendet einen nativen Dialog mit sichtbarem
Schließen-Button, Escape und Fokusrückgabe. Er unterbricht keinen anderen Dialog;
Fehler beim Laden sind nichtmodal und lassen sich wiederholen oder ausblenden.
Keine Cookies oder externe Abfragen für Anzeigehäufigkeit; alle Flächen und
Bedienziele verwenden die bestehenden Theme-Tokens.

„Statistik“ verwendet sechs schlichte Kennzahlen als Definitionsliste statt
dekorativer Karten, einen beschrifteten Von-/Bis-Datumsfilter und eine
Seitenübersicht. Tagesverlauf und Messdefinitionen sind aufklappbar. Tabellen
erscheinen erst ab 48rem und haben beschriftete, tastaturbedienbare Scrollbereiche.
Mobil ersetzen schlichte Listeneinträge die Tabellen: Seitenpfad beziehungsweise
UTC-Datum oben, darunter beschriftete Kennzahlen in zwei flexiblen Spalten.
Alle Werte sind ohne horizontales Scrollen sichtbar; lange Pfade und große
Schrift dürfen umbrechen. Nur die zur Breite passende Darstellung ist sichtbar
und für assistive Technik erreichbar. Desktop-Spalten behalten lesbare Breiten.
Zeitraum, UTC-Zuordnung, aktive Zeit und Messlücken werden
verständlich erklärt. Laden, Fehler mit Wiederholung, Leerzustand mit
„Website öffnen“ und erfolgreiche Auswertung sind eigene DOM-Zustände.
Filterwechsel benötigen keinen Seitenreload. Abmeldung entfernt Ergebnisse
und entwertet ausstehende Anfragen. Der optionale Website-Schalter misst erst
nach Zustimmung und bietet jederzeit Widerruf sowie sichtbaren Versandstatus.

„Abschnitte“ und „Blog“ sind eigenständige Bereiche der Seitendetailansicht.
Der konfigurierte Blog steht als eigene Section direkt unterhalb von „Abschnitte“,
niemals als Eintrag in der Abschnittsliste. Der Einstieg öffnet eine kompakte
Beitragsliste mit Anlegen-Aktion und Pagination.
Die Blog-Übersicht zeigt den Blognamen nur als Überschrift und darunter die
Inhaltssprache. In ihrer Navigation bleibt nur „Zur Seitenübersicht“ sichtbar;
zusätzliche Rückwege erscheinen erst im Beitragseditor oder der Kommentaransicht.
Leere Listen erklären den nächsten Schritt; schreibgeschützte Zugänge erhalten einen
passenden Hinweis. Ausschließlich Quill ist ein fest eingebauter Bestandteil des
Beitragseditors. Zusätzliche Felder kommen aus `blog.elements` und verwenden die
gleichen rekursiven Eingabemasken wie Abschnitte; ohne Definitionen bleibt der
Zusatzbereich unsichtbar. Titel und Kurzbeschreibung sind niemals fest eingebaut.
Die Toolbar folgt der schlichten Quill-Vorlage: weiße Fläche ohne einzelne
Buttonkonturen, originale Quill-Symbole und ein natives Absatzformat-Auswahlfeld.
Symbolbuttons haben zugängliche Namen, Tooltips, mindestens 48 × 48 CSS-Pixel,
sichtbaren Fokus und `aria-pressed`-Zustand. Mobil verteilt ein flexibles Raster
die Werkzeuge unabhängig von ihren Gruppen; die Absatzauswahl belegt zwei Plätze.
Eine Trennlinie grenzt die Toolbar von der Schreibfläche ab. Die mobile
Schreibfläche verwendet normale Fließtextgröße und kompakte Innenabstände;
ihre Mindesthöhe passt sich der Bildschirmhöhe an. Längere Texte lassen sie
mitwachsen, ohne zusätzlichen inneren Scrollbereich. Ab Tablet bleiben die
gruppierte Toolbar und die großzügige Desktop-Schreibfläche erhalten.
Keine funktionslosen Demo-Buttons: Medien bleiben konfigurierte Elemente.
Die Schreibfläche hat großzügige Innenabstände und gut lesbaren Fließtext.
Editor und Toolbar verwenden ausschließlich die zentralen
Rot-Weiß-Tokens. Die Textfläche hat einen zugänglichen Namen, Mehrzeilen-
Semantik, verknüpfte Feldfehler sowie einen Leerhinweis und Zeichenzähler.
Bibliotheksfehler erhalten eine Wiederholen-Aktion. Speichern und Nur-Lesen-Modus
deaktivieren auch die Contenteditable-Fläche und Toolbar. Ein Beitragswechsel
setzt die Undo-Historie zurück, ohne Benutzeränderungen als Ladeänderung zu markieren.
Der Editor nutzt dieselben Lade-/Erfolgs-/Fehlerzustände wie andere
Inhalte. Speichern übernimmt Text, konfigurierte Felder und Medien direkt auf die
Website und aktualisiert die titelbasierte URL samt Weiterleitung alter URLs.
Pflichtfelder und nichtleerer Beitragstext sind beim Speichern erforderlich.
Ein textlicher Status erklärt die Sichtbarkeit. „Ausblenden“ und „Anzeigen“ bleiben
bewusste, bestätigte Sichtbarkeitsaktionen; es gibt keine Entwürfe oder separate
Veröffentlichen-Aktion. Löschen verlangt Bestätigung. Eigene Lade- und
Erfolgstexte benennen die Aktion; Fehler bieten Wiederholen oder Konflikt-Neuladen.
Navigation und Sprachwechsel schützen ungespeicherte Texte; Versionskonflikte
bieten bewusstes Neuladen statt automatischem Überschreiben an.
Die einfache Beispielwebsite zeigt den Blog als verlinkte Titelliste; jeder
veröffentlichte Beitrag erhält eine eigene Unterseite mit H1, konfigurierten
Feldern, Beitragstext und einem klaren Zurücklink zum Thema. Navigation und
Abstände bleiben unverändert tokenbasiert; die Themenseite wird in der
Beitragsansicht als übergeordneter Ort markiert.
Bei aktivierten Kommentaren ergänzt die Beitragsseite eine schlichte Liste und
ein Formular mit sichtbaren Labels für Name und Kommentar. Der Hinweis erklärt
öffentliche Anzeige und redaktionelle Freigabe. Lade-, Fehler-/Wiederholen-,
Leer- und Erfolgszustände sind eigene DOM-Bereiche; Fehler sind an Felder und
eine fokussierbare Übersicht gebunden. Ausstehende Kommentare erscheinen nicht
öffentlich. Im CMS führt rechts in jeder Beitragszeile „Kommentare“ zur eigenen
Kommentaransicht mit Zurücklink zur Beitragsübersicht. Der Beitragseditor zeigt
keine Kommentare und lädt keine Moderationsdaten. Eine beschriftete native Auswahl
„Kommentarfunktion für diesen Beitrag“ bietet Deaktiviert, Mit Freigabe und Direkt
veröffentlichen, mit eigenem Speicherbutton. Änderungen gelten sofort für neue
Kommentare; ausschließlich die CMS-Auswahl entscheidet. Ungespeicherte Auswahl wird geschützt,
Laden und Speichern deaktivieren die Auswahl, Fehler erhalten sie. Besucherhinweis
und Erfolgsnachricht unterscheiden direkte Veröffentlichung und Freigabe.
Die Kommentaransicht enthält einen kompakten
Statusfilter, lineare Kommentarzeilen und Freigeben/Ausblenden/Löschen-Buttons.
Moderatorzugänge dürfen diese Aktionen trotz schreibgeschütztem Beitrag nutzen.
Deaktivierte Blogs zeigen in der Kommentaransicht einen entsprechenden Hinweis;
vorhandene Kommentare bleiben verwaltbar. Keine Inline-Styles,
keine Kommentare als HTML; alle Flächen, Abstände und 48-Pixel-Bedienziele verwenden
das bestehende Theme.

„Allgemein“ zeigt Standardtitel und Favicon wie SEO und Sprache als kompakte
Zeile. Alle fünf Einstellungsbuttons verwenden `--settings-action-width`,
begrenzt auf die verfügbare Breite; Dialogaktionen behalten ihre eigenen Größen.
Standardtitel und Favicon erscheinen in der
Zeile „Titel und Favicon“ mit Beschreibung und „Bearbeiten“-Button. Das
einspaltige Formular öffnet sich im gleichen responsiven nativen Dialog wie
die übrigen Einstellungen. Daten werden beim ersten Öffnen geladen;
Schließen und Escape erhalten ungespeicherte Eingaben, während Speichern
sind beide gesperrt. Der Fokus kehrt zum Auslöser zurück. Lade-, Fehler-,
Leer- und Erfolgszustände bleiben im Dialog. Eine kleine Vorschau ergänzt die Dateiauswahl; ohne Icon erscheint
ein verständlicher Leerzustand. Technische Optimierungseinstellungen bleiben
unsichtbar. Upload und Speichern verwenden denselben normalen Lade-/Fehlerstatus.
Beim Favicon genügt ein quadratisches Bild ab 512 × 512 Pixeln. Die kurze Hilfe
verweist auf den vorhandenen Zuschnitt; ICO-, PNG-, Apple- und Manifest-Varianten
entstehen automatisch ohne technische Auswahlfelder. Uploadfehler stehen direkt
am verknüpften Dateifeld und erhalten Titel und Dateiauswahl. Vorschau und Bearbeitung
verwenden getrennte Größen, damit erneutes Bearbeiten die Auflösung nicht reduziert.
Bild- und Videofelder zeigen eine Desktop-Dateiauswahl; darunter öffnet
„Mobile-Variante hinzufügen (optional)“ die zweite Dateiauswahl samt eigener
Bildbearbeitung und Alternativtext. Vorhandene Mobile-Varianten bleiben geöffnet.
Ein kurzer Hinweis erklärt die Desktop-Datei als Fallback. Entfernen einer
Variante bleibt lokal bis zum Speichern; eine Mobile-Datei benötigt eine
Desktop-Datei. Fehler öffnen die betroffene Variantengruppe automatisch.
Dateiauswahlen benennen, was sie aufnehmen: „Bild auswählen“/„Bild ersetzen“,
„Video auswählen“/„Video ersetzen“, „Favicon auswählen“/„Favicon ersetzen“
oder „Bilder hinzufügen“ statt des nativen leeren Dateinamens („Keine ausgewählt“).
Das native Eingabeelement bleibt beschriftet, fokussierbar und tastaturbedienbar.
Gespeicherte und neu ausgewählte Bilder erhalten kleine, proportional eingepasste
Vorschauen, auch in Bilderserien und Mobile-Varianten. Ladefehler bieten einen
gezielten Wiederholen-Button; lokale Vorschau-URLs werden beim Neurendern freigegeben.
Bildfelder bieten eine optionale Bearbeitung im gemeinsamen nativen Dialog:
AppBar mit Abbrechen/Fertig, große Bildfläche und Werkzeugnavigation unten
(„Filter“, „Anpassen“, „Format“), wie eine mobile Foto-App. Keine Desktop-Seitenleiste
und keine Kontur um jede Aktion. Funktionale Linien-SVGs ergänzen ausschließlich
die beschrifteten Bildwerkzeuge; die übrige CMS-Navigation bleibt unverändert.
Die Foto-Arbeitsfläche verwendet einen neutral dunklen Hintergrund; AppBar und
Werkzeugdock bleiben weiß mit roten Akzenten. Die Vorschau besitzt eine eigene
begrenzte Fläche: Das Canvas wird proportional eingepasst und darf niemals
Metadaten oder Werkzeuge überdecken, auch nicht bei Hochformat und Panorama.
Zurücksetzen und Vergleich sind benannte, fokussierbare Symbolbuttons in einer
separaten Bild-Toolbar. Die drei Werkzeugtabs sind kompakt zentriert;
kein flächiger Aktivzustand über ein Drittel der gesamten Desktopbreite.
Achtzehn Filteransichten inklusive Original zeigen echte Miniaturen in einem
responsiven Raster: regulär drei Spalten mobil, vier auf mittleren und sechs auf
breiten Werkzeugflächen. Bei großer Schrift oder schmalem Querformat reduziert
sich die Spaltenzahl. Nur die Auswahl scrollt vertikal; Filtername und Stärkeregler
bleiben außerhalb der Scrollfläche. Keine horizontale Filterleiste.
Sechs Instagram-inspirierte Looks stehen direkt nach Original; die zugeordnete
Beschreibung kennzeichnet sie als eigene Nachbildungen, nicht als Originalfilter.
Helligkeit, Kontrast, Sättigung, Wärme, Farbton, Schärfe, Weichzeichnen und Vignette
besitzen jeweils einen nativen Regler mit Wert; eine kompakte Auswahl wechselt
die sichtbare Korrektur. Die Korrektur-Buttons umbrechen in mehrere Zeilen;
bei Platzmangel scrollt diese Auswahl vertikal, getrennt vom sichtbaren Regler.
Regler bleiben während der Vorschau bedienbar; der jüngste Wert gewinnt.
Der Effektvergleich ist ein beschrifteter Toggle; währenddessen keine Bildübernahme.
Zuschnitt per Ziehen/Tippen zeigt Raster und abgedunkelten Außenbereich direkt
im Canvas. Formatvorlagen, Zentrieren, Pfeiltasten und optionale Pixelwerte
bieten Alternativen. Zuschnitt bestätigen/verwerfen auch direkt bei der Vorschau.
Die AppBar bleibt erreichbar, Werkzeugleiste und Arbeitsfläche sind separat
bedienbar. Mobil vollflächig mit Safe-Area-Abständen; am Desktop zentriert.
Alle Aktionen sind per Tastatur bedienbar, mit sichtbaren Labels und 48-Pixel-Zielen.
Laden, Fehler mit Wiederholen, Leerzustand und Erfolg stehen im Dialog.
„Fertig“ verändert nur die lokale Dateiauswahl; erst das Formular speichert.
Abbrechen/Escape beendet die Verarbeitung ohne Inhaltsänderung und stellt den
Fokus wieder her. Die Berechnung läuft im Worker; Encoder-Details bleiben verborgen.
Konfigurierte `general`-Felder erscheinen darunter als eigener einspaltiger
Bereich „Weitere Website-Inhalte“, getrennt von festen Einstellungen. Er nutzt
die identischen Element-/Container-Masken wie Abschnitte, jedoch mit sofortiger
Übernahme und Pflichtprüfung beim Speichern. Sprachkontext, Nur-Lesen-Hinweis,
Leerzustand und verlinkte Feldfehler bleiben sichtbar. Medien werden erst beim
gemeinsamen Speichern verarbeitet. Navigations- und Sprachwechsel schützen
ungespeicherte Eingaben; Versionskonflikte bieten bewusstes Neuladen an.

„Allgemeines SEO“ ist eine Navigationszelle und öffnet als eingeschobene Seite
(`#general/seo`, Breite bis `--dialog-max`). „‹ Allgemein“, Browser-Zurück und Escape geben
den Fokus zum Auslöser zurück und erhalten Entwürfe. Während des Speicherns
wird Schließen verhindert. SEO hat eigene Lade-/Fehler-/Leer-/Erfolgszustände
und wird unabhängig vom Hauptformular gespeichert. Eine aufklappbare Vorschau
zeigt die Head-Tags ausschließlich als Text.
Die Vorschau umfasst Titel, Meta-Tags und JSON-LD als Startseiten-Beispiel;
ein zugeordneter Hinweis erklärt Platzhalter, Feldabhängigkeiten und noch nicht
gespeicherte Bilddateien. Sie führt keine Scripts aus und löst keine Speicherung aus.

Der SEO-Dialog bietet einen Textsprachwähler mit allgemeiner Vorgabe und
Sprachvarianten. Website-Identität und Bildfelder verwenden dieselben
Formular-Tokens; die optionale Search-Console-Verifizierung bleibt unter
„Erweitert“ eingeklappt. Vorhandene Bilder erscheinen als Vorschau direkt unter
dem Label (kein „ansehen“-Link; nur Videos ohne Vorschau behalten ihn), neue
Dateien werden erst beim Speichern übernommen. Das Standard-Vorschaubild zeigt den
1,91:1-Ausschnitt von Link-Karten, das Logo bleibt unbeschnitten.
Auch Vorschaubild und Herausgeber-Logo nutzen die kompakte Dateiauswahl aus
„Inhalt“: „Bild auswählen“ oder „Bild ersetzen“, dazu aktiver Dateistatus und
gemeinsame kleine Bildvorschau mit Laden/Fehler/Wiederholen. Nach erfolgreichem
Speichern zeigt sie das gespeicherte Bild, obwohl das Upload-Feld geleert wird.
Auswahl und lokale Bearbeitung bleiben bei Fehlern und beim Schließen erhalten;
Entfernen wirkt erst beim Speichern. Statt einer Checkbox gibt es eine Schaltfläche,
die nur erscheint, wenn sie etwas bewirkt: „Bild entfernen“ bei gespeichertem Bild,
„Entfernen rückgängig“ bei vorgemerktem Entfernen, „Auswahl verwerfen“ bei neuer Auswahl. Temporäre Vorschau-URLs werden beim Wechsel
des Bildes freigegeben.
Plattformspezifische Kontofelder und Vorschau-Auswahllisten entfallen; technische
Sharing-Tags werden automatisch aus Titel, Beschreibung und Vorschaubild abgeleitet.
SEO-Feldfehler erscheinen nach dem Verlassen des Felds und werden bei Korrektur
aktualisiert. Erst beim fehlgeschlagenen Speichern wandert der Fokus zur verlinkten
Fehlerübersicht. Links öffnen bei Bedarf „Erweitert“ und die betroffene Textsprache;
Fehler sind zusätzlich mit `aria-invalid` und `aria-describedby` am Feld verknüpft.

„Social-Media-Profile“ und „Sprache und Darstellung“ erscheinen wie SEO als
kompakte Zeilen mit Überschrift, kurzer Beschreibung und sekundärem Button.
Die detaillierten, getrennten Formulare öffnen sich in nativen Dialogen mit
demselben responsiven Layout und Fokusverhalten wie SEO. Daten werden erst beim
Öffnen geladen; Schließen erhält Entwürfe und ist während des Speicherns gesperrt.
Social-Media-Profile stehen in einer umrandeten Liste (`social.css`) mit
Trennlinien: Jede Zeile hat einen Kopf mit Initial-Badge, Name, Domain und ruhigen
Icon-Aktionen (hoch, runter, entfernen in Fehlerfarbe), darunter URL und
Anzeigename, ab 40rem nebeneinander, darunter die Checkbox „Auf der Website
anzeigen“. Ausgeblendete Zeilen tragen einen grauen Chip „Ausgeblendet“ und einen
gedämpften Kopf. Kein Drag-Zwang; nach dem Verschieben bleibt
der Fokus auf dem Button. Der Leerzustand ist ein gestrichelter Hinweiskasten;
darunter „Profil hinzufügen“ mit Zähler „X von maximal 20 Profilen“. Auswahlwerte kommen vom Server. Beide Bereiche haben eigene
Lade-/Fehler-/Leer-/Erfolgszustände und speichern unabhängig von Titel/Favicon/SEO.
Feldfehler nutzen `aria-describedby`; die fokussierbare Fehlerzusammenfassung
verlinkt Felder. Verbindungsfehler erhalten alle Eingaben.
Aktive Website-Sprachen werden per Checkbox-Liste mit Sprachkürzel festgelegt; die
Standardsprache kann nur aus aktiven Sprachen gewählt werden. Der Header-Wähler
ändert den Bearbeitungskontext, nicht die Sprache der Verwaltung. Bei null oder
einer Sprache ist er unsichtbar und besitzt eigene Lade-/Fehler-/Leer-/Erfolgszustände.

Die Benutzerverwaltung verwendet einen kompakten Kopfbereich: Benutzeranzahl
und Zugangsinformation links, „Benutzer anlegen“ rechts (mobil mit Umbruch).
„Benutzer anlegen“ öffnet einen nativen Dialog im Dashboard, keine separate
Registrierungsseite. Name, Benutzername, Passwort und Gruppe haben sichtbare
Labels; Speichern erfolgt per AJAX und aktualisiert Benutzerliste und Anzahl.
Dashboard und Registrierung verwenden nur ein Passwortfeld, ohne Wiederholung.
Ein beschrifteter Anzeigen/Verbergen-Button mit `aria-pressed` schaltet die
Klartextanzeige; beim Schließen oder Zurücksetzen wird das Passwort wieder verborgen.
Fehler erhalten Eingaben und bieten Wiederholen; Schließen/Escape sind während
des Speicherns gesperrt. Erfolg oder Abmeldung entfernen die Passwortwerte.
Benutzerzeilen sind ein responsives Grid ohne dekorative Karten: ab Desktop
Benutzername, Name, Gruppe und Aktionen nebeneinander; auf kleineren Bildschirmen
untereinander. Speichern und Löschen bleiben in einer gemeinsamen Aktionsgruppe.
Löschen ist eine zurückhaltende sekundäre Aktion mit ausdrücklicher Bestätigung,
keine konkurrierende Primäraktion. Alle Felder behalten sichtbare Labels.

Alle angemeldeten Gruppen öffnen „Passwort ändern“ in der Kopfzeile.
Administratoren haben dieselbe Aktion zusätzlich an jeder Benutzerzeile. Ein
gemeinsamer nativer Dialog nennt das Zielkonto, erklärt den Widerruf anderer
Sitzungen/API-Zugänge und verlangt beim eigenen Konto das aktuelle Passwort.
Bei anderen Konten ist nur das neue Passwort nötig. Es gibt kein Wiederholungsfeld;
beide Passwortfelder haben eigene Anzeigen/Verbergen-Buttons und passende
Autocomplete-Werte. Schließen, Escape, Erfolg, Abmeldung und Kontowechsel löschen
die sensiblen Werte; Fehler erhalten sie für eine bewusste Korrektur. Speichern
sperrt Schließen/Escape und doppelte Aktionen. Feldfehler, ein leerer Formularhinweis,
Ladezustand, Wiederholen und Erfolg sind sichtbar im DOM. Eine Snackbar bestätigt
Erfolg. Die gleich breiten Schließen-/Speichern-Aktionen stehen nebeneinander.
Der Anfangsfokus liegt auf der Überschrift, nach Schließen wieder am Auslöser.

„API-Zugänge“ an jeder Benutzerzeile öffnet für Administratoren einen nativen
Dialog mit Benutzer/Gruppe, Name und UTC-Ablaufdatum. Es gibt keine zusätzliche
Rechteauswahl: Die aktuelle Benutzergruppe bestimmt alle API-Rechte. Die Liste
zeigt Status, Ablauf, letzte Verwendung und einen bestätigungspflichtigen Widerruf.
Laden, Fehler mit Listenaktualisierung, Leerzustand und Erfolg sind eigene DOM-
Bereiche. Nach Erstellung erscheint der Token einmalig in einem beschrifteten,
schreibgeschützten Textfeld; Schließen, Abmeldung und Seitenwechsel entfernen ihn.
Der Tokenbereich nutzt die volle Dialogbreite, dezente rote Hervorhebung und eine
gut lesbare Monospace-Schrift. „Token kopieren“ bietet Lade- und Erfolgsfeedback;
bei blockierter Zwischenablage wird der Text zur manuellen Übernahme markiert.
Die AppBar mit Schließen bleibt beim Scrollen sichtbar. Name und Ablaufdatum
stehen ab Tablet nebeneinander, mobil untereinander; Erstellen und vorhandene
Zugänge sind durch dezente Linien getrennt. Nach Erstellung klappt das Formular
ein, damit Token und Zugangsliste im Fokus bleiben; es lässt sich wieder öffnen.
Status und lesbare UTC-Daten stehen
direkt am Zugang, Widerrufen daneben beziehungsweise mobil darunter.
Während Schreibvorgängen sind Schließen und doppelte Aktionen gesperrt. Unsichere
Erstellungsfehler bieten Listenaktualisierung statt automatischer Wiederholung.

„Visuell bearbeiten“ ([VISUAL-EDITOR.md](VISUAL-EDITOR.md)) ist ein Vollbild-Dialog,
nur ab 64rem; darunter ein Hinweis statt der Oberfläche. Oben Titel mit Seite, Pfad und
Sprache, ein Segment-Umschalter Desktop/Mobil (Radios, 48 px hoch), eine Statuszeile und
„Schließen“. Links die Website auf `--color-surface-muted`, mobil in wählbarer Breite (Auswahl mit
Vorgaben neben dem Umschalter, runder Ziehgriff als `role="slider"` am rechten Rand mit
Breitenanzeige darunter) mit Kontur und Popover-Schatten. Rechts eine 20–26rem breite Leiste: zuerst die Abschnittsliste als
Buttons; ein Klick auf der Seite zeigt nur das Feld (Kontextzeile Abschnitt · Container, Feldname als Überschrift), die Liste den ganzen Abschnitt; darunter eine fixierte Fußleiste
mit „Abschnitt speichern“. Laden zeigt eine Hinweiskarte mit pulsierendem Punkt über der
Seite, Fehler eine Karte mit „Erneut versuchen“; nicht anklickbare Seiten und Seiten ohne
Abschnitte haben eigene Hinweise. Im Rahmen nutzt `visual-frame.css` eigene Variablen
(`--vizyon-visual-*`, Werte aus `--color-primary`): gestrichelte Kontur für den aktiven
Abschnitt, 2 px rote Kontur bei Hover und Auswahl, ein rotes Etikett „Abschnitt · Feld“.

Jede datengestützte Oberfläche bildet alle vier Zustände explizit im DOM ab:

| Zustand | Darstellung und Verhalten |
| --- | --- |
| Laden | „Wird geladen …“ oder Skeleton nach `--delay-loading` (1 s) einblenden, damit schnelle Ladevorgänge nicht flackern; Region mit `aria-busy` markieren und doppelte Aktionen verhindern. |
| Fehler | Verständliche Meldung und Button „Erneut versuchen“; vorhandene Eingaben erhalten. |
| Leer | Ursache oder Kontext erklären und eine passende Aktion anbieten, etwa „Ersten Eintrag erstellen“. |
| Erfolg | Daten rendern, Ladeanzeige entfernen und `aria-busy` zurücksetzen; Speichern sichtbar bestätigen. |

Statusmeldungen über `role="status"`, dringende Fehler über `role="alert"`
ankündigen. Fokus bei Aktualisierungen erhalten.

Im Funnel: Eine Adresse zum Kopieren steht als markierbarer Text über dem Button „Adresse kopieren“ mit Statusmeldung. Zahlen, die sich nicht je Quelle trennen lassen, zeigen „nicht je Quelle“ statt 0.

### Bereich „Funnels“ (`#funnels`, `funnel.css`)

Keine Tabs und keine freie Zeichenfläche. Jede Einstellung hat genau einen Ort.

- **Liste** (Einstieg): Überschrift, „Neuer Funnel“, eine Zeile je Funnel mit
  Symbol der Art (Datei oder Newsletter), Name, Badge nur bei „Entwurf“ und vier
  Zahlen der letzten 30 Tage (Besucher, Eingetragen, Bestätigt, Ziel; „–“ ohne
  Daten). Die ganze Zeile ist der Link. Darunter als ruhiger Link „Alle
  Kontakte“ und der Abschnitt „Freie Downloads“ (Dateien ohne Formular).
  Unter 48rem stehen die Zahlen mit Beschriftung im Raster unter dem Namen.
- **Neuer Funnel:** zuerst die Art („Mit Datei (Lead-Magnet)“ oder „Nur
  Newsletter-Anmeldung“), dann nur die nötigen Felder, dann der Funnel.
- **Funnel** (`funnel-detail.css`): Kopf mit Zurück-Link, Name, Zeitraum,
  „N Kontakte“ und Zahnrad „Einstellungen“. Darunter die Karte „Trichter“:
  je Station Name, Balken (`progress`, `aria-hidden`), Zahl und Quote mit
  Richtwert; Warn- oder Erfolgsfarbe, dazu „darunter“ bzw. „erreicht“ für
  Screenreader. Dann der „Nächste Schritt“ (Warnfläche, Erfolgsfläche oder
  ruhig) und die Kostenzeile. Darunter drei Gruppen-Karten; jede Zeile (Symbol,
  Name, kurze Angabe) ist ein Link ab 48px Höhe, der gewählte trägt
  `aria-current`. Große Zahlen stehen nur im Trichter. Unter 40rem stehen Balken
  und Angaben unter dem Namen.
- **Seitenfeld:** erscheint nur mit gewähltem Schritt; ohne ihn nutzt der Inhalt
  eine Lesebreite von höchstens 52rem. Ab 64rem steht es rechts und läuft mit,
  darunter folgt es auf die Gruppen. Jedes Feld hat „Speichern“,
  „Ungespeicherte Änderungen.“ und eine Erfolgs- oder Fehlermeldung; wer das Feld
  verlässt, wird gefragt. Gewählter Schritt und Einstellungsabschnitt stehen in
  der Adresse, Zurück und Neuladen funktionieren.
- **Einstellungen:** drei Abschnitte als Unterseiten: „Angebot“, „Formular und
  Seite“, „Versand“. Tags stehen nur unter „Versand“.
- **Varianten** (Landingpage bzw. Verkaufsseite): erst die Vergleichsliste (je Variante Name, Temperatur,
  „Beste Eintragungsrate“ bzw. „noch zu wenig Daten“, Zahlen im Raster `funnel-hook-numbers`) mit der
  Verteilung als Checkbox, dann die Reiter (`role="tablist"`, Pfeiltasten, Pos1/Ende, 48 px, brechen um) und
  daneben „Variante hinzufügen“ (höchstens 10 Aufhänger). Geerbte Felder: gedämpfte Schrift, gestrichelter
  Rahmen, „wie Standard“; Abweichungen: Marke „Abweichung“ und „Zurück zum Standard“.
- Was aufklappt oder weiterführt („Bearbeiten“, „Seite ansehen“), ist als Button gestaltet, nicht als Textzeile.
- Reihenfolge der E-Mails ändert man mit „Nach oben“ und „Nach unten“, ohne
  Ziehen.

Ergebnis: die Kostenzeile im Trichter (`funnel-costs`) mit Betrag, Urteil als
Marke, Satz zur Begründung und Link „Kosten erfassen“ bzw. „Ergebnis ansehen“ zum
Seitenfeld „Ergebnis“ (Kennzahlen im Raster, Vergleich je Quelle und Aufhänger,
Formular mit eigenem Speichern-Button). Das Urteil steht immer als Wort da, nie
nur als Farbe.

## Barrierefreiheit und Bewegung

Alle Funktionen sind per Tastatur bedienbar. `:focus-visible` erhält eine Kontur
mit `--color-focus`, `--focus-width` und `--focus-offset`; sie darf weder
entfernt noch verdeckt werden. Semantische Elemente, logische Überschriften,
Skip-Link und aussagekräftige Bildalternativen verwenden; dekorative Bilder
bekommen leeres `alt`, reine Icon-Buttons einen zugänglichen Namen.

Animationen nutzen ausschließlich `transform` und `opacity`. Keine
`transition: all`. Bei `prefers-reduced-motion: reduce` entfallen dekorative
Animationen und sanftes Scrollen. Statusfeedback bleibt sichtbar.

## Prüfung vor Freigabe

Bei 320, 375, 768, 1024 und 1440 CSS-Pixeln sowie 200 % Textvergrößerung prüfen:
Lesbarkeit, Umbruch, Touch-Ziele, Fokus, alle Datenzustände und Farbkontraste prüfen.

## Bereich „E-Mails“

Unterbereiche als Tabs (`.appointment-tabs`): E-Mails, Systemtexte, Versand,
Newsletter-Dienst. Listenzeilen (`.emails-row`) sind ganze Links oder Karten mit
einer Aktion. Beim Bearbeiten nennt die Seite, wo die E-Mail verwendet wird;
„Löschen“ ist dann gesperrt. Die Systemtexte öffnen als Dialog.
