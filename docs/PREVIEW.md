# Vorschau ungespeicherter Änderungen

„Speichern“ übernimmt Inhalte direkt auf die Website ([DIRECT-SAVE.md](DIRECT-SAVE.md)).
„Vorschau“ zeigt vorher, wie die Website mit den **ungespeicherten** Eingaben aussähe –
nur für die angemeldete Person, ohne Datenbankänderung.

## Wo

| Editor | Vorschau zeigt | Seite |
| --- | --- | --- |
| Seitentitel, Seitenspezifisches SEO | neuer Titel/SEO, gespeicherte Abschnitte | die Seite |
| Abschnitt | dieser Abschnitt ungespeichert, übrige wie gespeichert | die Seite |
| Blogbeitrag (neu oder bestehend) | Beitrag inkl. Rich Text und Medien | künftige Beitrags-URL |
| Popup-Kampagne | Popup sofort, ohne Verzögerung und Zeitraum | erste Zielseite, sonst Startseite |
| Weitere Website-Inhalte | allgemeine Felder | Startseite der Sprache |

Der Button steht neben „Speichern“ und folgt dessen Sichtbarkeit: Wer nicht speichern
darf, sieht keine Vorschau. Die Vorschau öffnet sich in einem wiederverwendeten Tab
„Vorschau“; erneutes Klicken aktualisiert ihn.

## Ablauf

1. Der Editor baut seine normale Speicher-Payload (`payload`, Dateien `f0 …`).
2. `preview.js` ersetzt Dateien durch `blob:`-URLs des Admin-Tabs und sendet
   `POST /api/v1/admin/preview` mit `{target, payload, uploads}` (Session + CSRF).
3. `PreviewService` wählt je `target.kind` (`page`, `section`, `post`, `popup`,
   `general`) eine Strategie (`PreviewBuilder`). Sie validiert mit denselben Klassen
   wie das Speichern (`PageInput`, `SectionInput`, `BlogInput`, `CampaignInput`) und
   denselben Rechten; Medien prüft `PreviewMedia` statt `SectionMedia`.
4. Das Ergebnis (`PreviewDocument`) liegt bis zu einer Stunde in der eigenen Session
   (höchstens zehn, je 4 MiB). Antwort: `201 {url: "/admin/preview/<token>"}`.
5. `GET /admin/preview/<token>` rendert über `WebsitePageView` das echte
   Website-Template mit den Überschreibungen und fügt nach `<body>` ein Banner ein.

Unterschied zum Speichern: Fehlende Pflichtinhalte in Abschnitten, allgemeinen
Inhalten, Popup-Inhalten und im Beitragstext blockieren die Vorschau nicht, damit
halbfertige Entwürfe ansehbar sind. Formate, Längen, Instanzregeln, Medienzugehörigkeit,
Kampagnenname/-einstellungen und Seitentitel/SEO werden wie beim Speichern geprüft.

## Grenzen und Sicherheit

- Nichts wird geschrieben, optimiert oder gelöscht; die öffentliche Website bleibt unverändert.
- Neue Dateien verlassen den Browser nicht. Ihre `blob:`-URL gilt nur, solange der
  Admin-Tab offen ist; danach zeigt die Vorschau sie nicht mehr.
- Antworten tragen `Cache-Control: no-store`, `X-Robots-Tag: noindex, nofollow` und
  `Referrer-Policy: no-referrer`; Statistik wird nicht erfasst.
- Der Vorschau-Tab erhält `opener = null`: Website-Skripte erreichen den Admin-Tab nicht.
- Andere Konten, abgemeldete Sitzungen und API-Tokens sehen keine Vorschau (`401`).
- Links in der Vorschau führen zur veröffentlichten Website.
- Ohne angebundene Website-Seite mit Adresse in der Sprache antwortet die API
  `404 preview_unavailable`; der Editor zeigt die Meldung neben dem Button.

`PreviewReader::previewPage()` ([CMS-READ-API.md](CMS-READ-API.md)) bleibt ein
getrennter PHP-Vertrag für gespeicherte Entwürfe und wird hier nicht verwendet.

Seitenvorschauen starten vom veröffentlichten Stand, bei ausgeblendeten Seiten vom gespeicherten
Bearbeitungsstand (`PageState`). Den visuellen Editor beschreibt [VISUAL-EDITOR.md](VISUAL-EDITOR.md).

Tests: `composer test:preview` (`tests/preview.php`), `tests/preview-ui.mjs`.
