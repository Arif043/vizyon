# Changelog

## Unreleased

### Entfernt: Brückenseite (inkompatibel)

Ein Blogbeitrag oder eine normale Seite, die auf die Landingpage verlinkt oder das Formular einbettet, ist die
Brückenseite. Der Funnel hat dafür keinen Baustein mehr, und der Link eines Aufhängers zeigt immer auf die
Landingpage bzw. Verkaufsseite.

`vendor/bin/vizyon migrations migrate` (`Version20270110090000`) löscht die Brückenseiten samt ihren Bildern und
Videos, die Angabe an den Aufhängern und die Zähler. Vorher sichern: Der Rückbau legt nur die Spalten wieder an.
Links auf bisherige Brückenseiten enden mit 404. Danach `composer assets` und `vendor/bin/vizyon routing:publish`.

| Entfällt | Stattdessen |
| --- | --- |
| `funnelTemplates.<name>.for: ["bridge"]` | Wert entfernen, sonst wird `config/cms.json` abgelehnt |
| `templates/website/funnel/bridge.php` | Datei löschen; Beitrag oder Seite verwenden |
| `$target` in Funnel-Templates | entfällt |
| Seitenrolle `bridge`, `hooks[].bridge`, `hooks[].formUrl` | `hooks[].url` |
| `step` `bridge`, `bridge-click`; `bridgeViews`, `bridgeClicks` | entfällt |

### Geändert: Aufhänger und Landingpage sind ein Baustein

- Die „Formularseite“ heißt jetzt „Landingpage“; der Baustein „Aufhänger“ entfällt. Seine Aufhänger sind
  Varianten-Reiter der Landingpage (bei Verkaufs-Funnels der Verkaufsseite) mit Vergleich, Zufallsverteilung,
  Quellen und Links.
- Abweichungen gibt es nur noch auf Landingpage, Verkaufs- und Bewerbungsseite. **Inkompatibel:**
  `vendor/bin/vizyon migrations migrate` (`Version20270109090000`) löscht vorhandene Abweichungen von Dankeseite
  und Angeboten; der Rückbau stellt sie nicht wieder her. Vorher sichern.
- Im Dashboard lassen sich Varianten nicht mehr umsortieren, der Standard nicht löschen.
- Der Hash `#funnels/<id>/hooks` entfällt.
- Die eingebaute Vorlage der Landingpage heißt „Standard-Landingpage“.

### Upgrade: Funnel-Seiten entstehen im Dashboard (inkompatibel)

1. Sicherung anlegen. In `config/cms.json` für jede Seite, die als Funnel-Seite diente, eine gleichnamige Vorlage unter
   `funnelTemplates` anlegen, die alte Seite samt `funnel`-Block und ihren Eintrag in `config/website.php` entfernen.
2. `vendor/bin/vizyon migrations migrate` (`Version20270108090000`): legt `cms_funnel_pages` an und übernimmt Pfad,
   Vorlage, Texte, Bilder und Abweichungen je Aufhänger. Seiten ohne bisherige Adresse bekommen eine Vorschlagsadresse
   (`…-danke`, `…-angebot`, `…-extra`, `…-bewerbung`). Wiederholbar, mit Rückbau.
3. Website nach der Tabelle umstellen, `composer assets`, dann `vendor/bin/vizyon routing:publish`.
4. Nicht übernommen: die Seiten „Nach dem Eintragen“ und „Vorbereitung“ (jetzt direkt auf der Seite). Bestätigungs-Links
   aus früher versendeten E-Mails (`/downloads/confirm`, `/downloads/unsubscribe`) gehen ins Leere.

5. Websites, die `Vizyon\Feature\Website\Service\WebsiteService` selbst zusammenbauen, übergeben zusätzlich das
   letzte Argument `funnelTemplates` (`?FunnelTemplateData`, nach `funnelRouter`), sonst endet jede Funnel-Seite
   mit 500. `FunnelTemplateData` entsteht aus `(array $directories, string $assets = '/assets/vizyon',
   ?Closure $station = null)`: Template-Verzeichnisse mit den eigenen zuerst und denen des CMS zuletzt, der
   Pfad der CMS-Assets und die Zusatzdaten einer Station (nötig für Bestellseiten).

| Bisher | Neu |
| --- | --- |
| Block `funnel` an einer Seite in `cms.json` | `funnelTemplates.<name>` mit `label`, `for`, `elements` |
| `templates/website/funnel-page.php` | `templates/website/funnel/<vorlage>.php` |
| `templates/website/funnel-step.php` | entfällt; `require $funnelStation;` |
| `$funnelPage`, `$funnelStep` | `$page` (`role`, `template`, `path`, `values`, `media`), `$funnel`, `$target` |
| `$funnelHook['values']`, `$funnelHook['media']` auf Seiten | `$page['values']`, `$page['media']` |
| Seite aus „Inhalt“ im Schritt (`pages`, `page`) | Seite des Funnels (`cms_funnel_pages`) |
| `hooks[].heading`, `intro`, `content` | Felder der Seite, Abweichungen in `variants[<Aufhänger>]` |
| `/apply/{id}`, `/buy/{id}` | frei gewählte Adresse der Seite |
| `/order/{id}`, `/order/{token}/…` | `/api/v1/funnels/{id}/order`, `/api/v1/orders/{token}/…` |
| `/downloads/confirm#<token>` | Dankeseite des Funnels `#<token>` |
| `/downloads/unsubscribe#<token>` | `/funnels/unsubscribe#<token>`; reserviert ist `/funnels` statt `/downloads` |
| `POST /api/v1/admin/funnels/{id}` mit Seiteninhalten | `POST /api/v1/admin/funnels/{id}/pages/{role}` |

### Neu: Der Funnel als Pfad aus Bausteinen

- Die Funnel-Seite im Dashboard zeigt alles auf einer Seite: Pfad mit Zahlen, Felder je Baustein, kein Einstellungsbereich.
- Neuer Funnel: Art und Name genügen, Seiten und Adressen entstehen mit.

### Upgrade: Funnels heißen jetzt auch technisch so

1. Sicherung anlegen, dann `vendor/bin/vizyon migrations migrate` (`Version20270106090000`,
   `Version20270107090000`). Beide benennen nur um, alle Daten bleiben, ein abgebrochener Lauf lässt sich wiederholen.
   - Tabellen: `cms_funnels` → `cms_funnel_setups`, `cms_download_offers` → `cms_funnels`, `cms_download_leads` →
     `cms_funnel_contacts`, `cms_download_funnel_days` → `cms_funnel_days`, `cms_download_offer_media` → `cms_funnel_media`.
   - Spalten: `offerId`/`offer_id` → `funnelId`/`funnel_id`, `offerTitle` → `funnelTitle`, `cms_products.fileOffer` →
     `fileFunnel`; Index- und Fremdschlüsselnamen ziehen mit.
   - Gespeicherte Kennungen: `download.confirm`/`download.followup` → `funnel.confirm`/`funnel.followup`
     (E-Mail-Ausgang und bearbeitete Systemtexte).
   Eigene SQL-Auswertungen, Sicherungsskripte und Datenbankrechte, die alte Namen nennen, anpassen.
2. `composer assets` in der Website (ausgelieferte Bausteine rufen die neuen Pfade auf).
3. Admin-API: `/api/v1/admin/downloads…` → `/api/v1/admin/funnels/settings`, `…/funnels/choices`,
   `…/funnels/contacts…`. Antworten und Parameter: `offers` → `funnels`, `offerId`/`offerTitle` → `funnelId`/`funnelTitle`,
   `?offer=` → `?funnel=`, `fileOffer` → `fileFunnel`. Skripte mit API-Token anpassen.
4. Öffentliche API: `/api/v1/downloads…` → `/api/v1/funnels…`, **ohne Alias**; die Liste steht unter `funnels`.
   `GET /api/v1/downloads/{id}/file` bleibt. Eigene Skripte einer Website anpassen.
5. Fehlercodes: `download_*` und `invalid_offer` heißen `funnel_*`, `invalid_funnel`, `invalid_contact_request`
   (`download_free` → `funnel_without_email`); `download_file_missing` und `invalid_download_file` bleiben.
6. Einstellung `download_limits_directory` → `visitor_limits_directory` (`var/visitor-limits`; die Stundenzähler
   beginnen neu). Alte Lesezeichen `#downloads…` im Dashboard werden nicht mehr weitergeleitet.

7. Website-Projekte: die Namen, die eine Website selbst verwendet, heißen ebenfalls nach den Funnels, **ohne Alias**.
   Nach `composer assets` die Website nach dieser Tabelle umstellen; die alten Ordner `js/downloads/` und
   `css/downloads.css` im Asset-Verzeichnis der Website löschen.

| Bisher | Neu |
| --- | --- |
| Baustein `templates/website/downloads.php` | `templates/website/funnels.php` |
| `templates/website/download-confirm.php` | `templates/website/funnel-confirm-page.php` (`funnel-confirm.php` bleibt der Inhalt darin) |
| `templates/website/download-unsubscribe.php` | `templates/website/funnel-unsubscribe-page.php` |
| Eigene Vorlage der Website `website/download-page.php` | `website/funnel-page.php` (ohne Umbenennen gibt es keine eigenen Funnel-Seiten) |
| Seitenschlüssel `vizyon_download_page` | `vizyon_funnel_page` |
| `$downloadPage` | `$funnelPage` |
| `$downloadOffer` | `$funnelId` |
| `$downloadHook` | `$funnelHookId` (`$funnelHook` bleibt: Inhalte des Aufhängers) |
| `$downloadsHeading`, `$downloadsKind` | `$funnelsHeading`, `$funnelsKind` |
| `$applicationOffer` (`application.php`) | `$applicationFunnelId` |
| `$offer` (`application-page.php`) | `$funnelId` |
| `$funnelStep['offer']` | `$funnelStep['funnelId']` |
| `$data['offer']` (Seiten unter `templates/website/sale/`) | `$data['funnel']` |
| `js/downloads/{public,confirm,unsubscribe,funnel-page,funnel,form,view}.js` | `js/funnels/…` |
| `js/popups/download.js`, `popupDownload()` | `js/popups/funnel.js`, `popupFunnel()` |
| `css/downloads.css` | `css/funnels.css` |
| `data-public-downloads` | `data-public-funnels` |
| `data-offer` | `data-funnel` |
| `data-download="…"` (Teile der Bausteine) | `data-funnel-part="…"` |
| `data-download="download"` (Knopf der Bestätigungsseite) | `data-funnel-part="confirm"` |
| `data-download-confirm`, `data-download-unsubscribe` | `data-funnel-confirm`, `data-funnel-unsubscribe` |
| Klassen `download-offers`, `download-offers-list`, `download-offers-error` | `funnels`, `funnels-list`, `funnels-error` |
| Klasse `download-offer` (Eintrag der Liste) | `funnel-card` |
| Klasse `download-offer-preview` | `funnel-image` |
| Klassen `download-offer-{description,hint,request,field,consent,privacy,trap,actions,inline,terms,direct,success}` | `funnel-{description,hint,request,field,consent,privacy,trap,actions,inline,terms,direct,success}` |
| Klassen `download-confirm-page`, `download-next-step` | `funnel-confirm-page`, `funnel-next-step` |
| IDs `download-offers-heading`, `download-unsubscribe-heading` | `funnels-heading`, `funnel-unsubscribe-heading` |
| Feld-IDs `download-<id>-<feld>` | `funnel-<id>-<feld>` |

Unverändert: die Adressen in versendeten E-Mails (`/downloads/confirm`, `/downloads/unsubscribe`) samt reserviertem Pfad
`/downloads`, die Datei-Auslieferung `GET /api/v1/downloads/{id}/file`, das Feldformat `"format": "download"` in
`config/cms.json`, die Datei-Fehlercodes und `data-funnel-page`, `data-funnel-next`, `data-funnel-offer` (das Angebot
nach dem Eintragen).

Wer Klassen des Cores direkt nutzt: `DownloadOffer` → `Funnel`, `DownloadLead` → `Contact`,
`DownloadFunnelDay` → `FunnelDay`, die bisherige `Funnel` → `FunnelSetup`, `LinkTarget` liegt jetzt im Feature `Email`.

### Änderungen

- Funnel templates: a page in `config/cms.json` may carry `"funnel": {"label", "elements"}` (elements like `blog.elements`, images, videos and image series included). Chosen as sign-up page of a funnel, each hook fills in these elements; the page template gets them as `$funnelHook['values']`. Without such a block nothing changes. Uploads travel with the funnel save as multipart and are owned in `cms_download_offer_media`; templates get them as `$funnelHook['media']`. Run `vizyon migrations migrate` (`Version20270105090000`) and `composer assets`. Websites with a copy of `funnel-step.php` update it. See [FUNNELS.md](docs/FUNNELS.md#funnel-vorlagen).
- Dashboard: the page of a funnel is rebuilt. A card "Trichter" counts people per station with bars, rates and guide values, names one next step and shows costs and verdict; below it three groups ("Besucher holen" with each hook and its sources, "Eintragen", "Danach") open the same panels as before. Replaces the chain of cards; deep links and the API are unchanged. Run `composer assets` (new `funnel-detail.css`).
- Sales funnels (`docs/SALES.md`): products, order form with order bump, upsell and downsell, payment through Stripe Checkout behind `PaymentGateway`, orders with CSV export, order e-mails and real revenue. Migration `Version20270104090000`; new settings `STRIPE_SECRET_KEY` and `STRIPE_WEBHOOK_SECRET`.
- Application funnels (third kind, for offers over about 2,000 euros): case study with e-mail sign-up, application with own questions and "fits when" rules, preparation page, appointment booking and follow-up that ends with the application. Applications with status and order value in the dashboard (CSV export, deletion); won ones are real revenue of the funnel. New public API `/api/v1/applications/{id}`, page `/apply/{id}`, template `templates/website/application.php`, system texts for confirmation and operator notification. Run `vizyon migrations migrate` (`Version20270103090000`) and `composer assets`. See [APPLICATIONS.md](docs/APPLICATIONS.md).
- Funnels show whether they pay for themselves: advertising costs per source and hook with a period, value per customer and close rate, cost per contact, request and customer, a verdict per funnel, source and hook (also in the funnel list). Revenue is an estimate until a funnel type registers a `RevenueSource` (tag `funnel.revenue`). New `POST /api/v1/admin/funnels/{id}/economics`; funnels carry `economics`. Migration `Version20270102120000`; run `vizyon migrations migrate`. See [FUNNELS.md](docs/FUNNELS.md#kosten-und-umsatz).
- Hooks outside: each hook has a channel text to copy, a temperature (hot, warm, cold) and an optional bridge page (a page of "Inhalt" or a published blog post) with its own views and clicks; `funnel-step.php` shows the way on there. "Aufhänger" is its own step of the funnel chain. Migration `Version20270102110000`; run `vizyon migrations migrate`. API (additive): hooks carry `channelText`, `temperature`, `bridge` and `formUrl`, `url` is the bridge page when one is set, funnels carry `bridgeChoices`, `hookStats` carries `bridgeViews` and `bridgeClicks`, download choices carry `hooks`, `POST …/views` accepts `step` `bridge` and `bridge-click`.
- Forms in posts, sections and popups can count for a chosen hook. The download field then stores `<offer>:<hook>`; templates that read the id themselves take the part before the colon. Websites with copies of `templates/website/downloads.php` update them; run `composer assets`.
- New dashboard area "E-Mails": reusable e-mails (create, preview, duplicate, delete when unused, "used in"), the system texts (moved from "Allgemein", `#general/mail-texts` leads to `#emails/system`), outbox with suppression list, and the newsletter service's e-mails read-only. See [EMAILS.md](docs/EMAILS.md).
- Breaking: follow-up e-mails are references. `series.mails[]` of the offer API and the `mail` steps of a funnel carry `{day, email}` instead of `subject` and `body`. Migration `Version20270102090000` turns existing texts and drafts into e-mails; run `vizyon migrations migrate`. Migration `Version20270102100000` adds a shortened address to new suppression entries.
- Funnel steps can use pages of "Inhalt" (sign-up page, page after signing up, thank-you page). Website templates of those pages include `templates/website/funnel-step.php`.
- Funnels have hooks ("Aufhänger"): up to 10 entry messages per funnel, each with internal name, heading and intro and its own address of the opt-in page (`?h=<id>`, combinable with `utm_source`). Unknown ids show the standard hook (the first). Optionally visitors without a hook link are spread over all hooks at random. Views, sign-ups, confirmations and goal clicks are counted per hook and source without cookies; contacts keep their first hook (CSV column "Aufhänger" replaces "Variante"). Forms outside the offer's own page count for the standard hook. See [FUNNELS.md](docs/FUNNELS.md#aufhänger).
- Breaking: the split test is gone. `page.headingB`, `page.introB`, `page.testSince` and the settings `headingB`/`introB` of the `optin` step are replaced by `hooks` and `hookRandom` (the `optin` step carries `heading` and `intro` only inside `hooks`); `test` of a funnel is replaced by `hookStats`; the public API sends `hook` instead of `variant`; `$downloadPage['variant']` is `$downloadPage['hook']` and the widget attribute `data-variant` is `data-hook`; `FunnelCounter::count()` takes a hook id. Websites with copies of `templates/website/downloads.php` update them and run `composer assets`.
- Migrations `Version20270101090000` and `Version20270101100000`: an existing variant B becomes the hook "Variante B" with distribution switched on, its contacts and counters follow it, all other numbers count for the standard hook. Rolling back keeps the sums but neither hooks nor variants.
- Funnels in a row: a step "Danach" after the follow-up series (next funnel without a new form, or a tag for ongoing e-mails in the newsletter service), buttons that lead to another funnel with counted transitions, a value ladder (stage and price per funnel, view `#funnels/ladder`), and the section's address is now `#funnels` (`#downloads…` is forwarded). Migration `Version20270102130000`.
- Dashboard "Funnels" rebuilt, replacing the three tabs and the pan/zoom diagram: a list of all funnels with four numbers of the last 30 days ("Neuer Funnel" asks the kind first), downloads without a form in "Freie Downloads", and per funnel a fixed vertical chain (Quellen, Formular, Nach dem Eintragen, Dankeseite, Ziel, Follow-up) with one panel per step and "Einstellungen" in three sections (Angebot, Formular und Seite, Versand; tags only there). Unconnected e-mails show as "Entwürfe" in the follow-up; stored step positions are unused. Hash routes changed: `#downloads/<id>` is now a funnel, downloads without a form are at `#downloads/free/<id>`. Run `composer assets` in the website (`css/funnel-canvas.css` is now `css/funnel.css`). The funnel and download APIs are unchanged, except that the contact list and CSV export accept `offer=<id>` (`422 invalid_offer`).
- The e-mails of a Reach automation no longer have to be assigned by hand: Reach names them in the steps of the automation, so `mail:send` reads those too (one request per automation). Each automation in `newsletter` of `GET /api/v1/admin/funnels` carries `trigger` (`segment`, `new_contact`, `other`) and `emails` (`id`, `wait` in minutes or `null`); `reachmail` steps carry `mail` and `wait`. Breaking: `settings.mails` of the `reach` step is gone and ignored (stored lists too, no migration needed), and `NewsletterReports` needs `flow()`.
- Funnels: one sender of the follow-ups per funnel. "Follow-up verschickt Vizyon" (default, existing funnels unchanged) or "Follow-up verschickt der Newsletter-Dienst (Hostinger Reach)". With the service, Vizyon sends no series of its own, the e-mail steps stay as marked drafts, scheduled e-mails are dropped on saving, and contacts confirmed meanwhile never start Vizyon's series. Choosing the service is refused while it is not set up or the offer has no newsletter consent. Run `vizyon migrations migrate` (`Version20261231120000`).
- Funnels: the tags of a funnel's contacts can be set in the diagram (the same field as "Tags in Hostinger Reach" on the offer), with a choice of the service's existing tags fetched by `mail:send`. Contacts transferred before are not re-tagged.
- Funnel API (additive): each funnel has `followUp`; `newsletter` has `tags` and `service`; saving a diagram accepts `followUp`. Breaking for own implementations: `NewsletterGateway` needs `name()`, `NewsletterReports` needs `tags()`.
- Newsletter sign-ups without a file: an offer of the new kind `newsletterOnly` ("Newsletter-Anmeldung anlegen" under Lead-Magnete) is a funnel like a file offer, without the lead-magnet step and without any download wording, with its own editable confirmation e-mail ("Newsletter-Bestätigung"). Websites show it with `$downloadsKind = 'newsletter'` or by its id; download lists leave it out. See [FUNNELS.md](docs/FUNNELS.md#newsletter-anmeldung-ohne-datei).
- Offer right after signing up: the new diagram step "Nach dem Eintragen" shows heading, text and a button under the notice to confirm the e-mail, for file and newsletter funnels; clicks are counted per source without cookies (`POST /api/v1/downloads/{id}/welcome`). `POST …/requests` answers with `welcome` when it is set up.
- API changes: offers carry `newsletterOnly`, and `file` is `null` for them (also in `$downloadPage`); redeeming the e-mail link of such an offer answers JSON instead of a file; funnels may have no `magnet` node and contain a `welcome` node. The confirmation page `download-confirm` was reworded; copies of it keep working and can add `data-download="heading"` and `data-download="explain"` for sign-up wording. Needs migration `Version20261231110000`.
- Funnels measure e-mails that Hostinger Reach sends. Tracked links (`GET /go/{offer}/{link}`, up to 20 per funnel) count clicks per day and redirect to the stored target; the diagram shows them as "Link in E-Mail". The step "Reach-Automation" shows started, running, completed and failed contacts and what starts the automation; its e-mails appear by themselves in the automation's order (at most 10), each with the wait before it and sent, opened, clicked and unsubscribed. The follow-up settings warn when an active automation starts for every new contact. `vizyon mail:send` fetches these numbers at most every 15 minutes (needs `REACH_API_TOKEN` and `REACH_PROFILE_UUID`) behind the new `NewsletterReports` interface; `Vizyon\Testing\FakeNewsletterReports` stands in for it. `GET /api/v1/admin/funnels` carries `clicks` per funnel and `newsletter`. Needs migration `Version20261231100000`. See [FUNNELS.md](docs/FUNNELS.md#zahlen-und-links-aus-e-mails).
- Vizyon receives the reports of the sending service at `POST /api/v1/mail/feedback/<MAIL_FEEDBACK_TOKEN>` (Mailjet's event webhook first, behind the `DeliveryFeedback` interface): a permanently bounced address ends its follow-up series and gets no e-mail at all any more, a spam complaint or an unsubscribe at the service counts as unsubscribing. Needs migration `Version20261231090000` (table `cms_mail_suppressions`, hashes only).
- `MAIL_HOURLY_LIMIT` caps the e-mails Vizyon sends within 60 minutes, for providers with a sending limit; what is over waits in the queue and `mail:send` reports it. Empty or 0 keeps the behaviour without a limit.
- The newsletter service is behind a neutral interface in the Mail feature: `Vizyon\Feature\Mail\Service\NewsletterGateway` and `NewsletterFailed` replace `ReachGateway` and `ReachFailed` of the Download feature, `HostingerReach` moved to the Mail feature, `ReachSync` is `NewsletterSync`, and `Vizyon\Testing\FakeReach` is `FakeNewsletter` (`TestApp::$newsletter`). Settings, API fields and behaviour are unchanged.
- Funnels for downloads: every file offered for an e-mail address becomes a measured funnel from form view to booked appointment. See [FUNNELS.md](docs/FUNNELS.md).
  - Next step: an offer with heading, text and one button on the page behind the e-mail link, shown once the download has started (section "Nach dem Download"); the first click per contact is counted. Free files show it under their link.
  - Follow-up e-mails: up to 10 e-mails per file on days after the confirmation, only for confirmed contacts with newsletter consent, sent by `vizyon mail:send`, each with the editable footer "Follow-up-Reihe: Fußzeile" and an unsubscribe link (`/downloads/unsubscribe`). A series can end when the contact books an appointment. Use either this or an automation in Hostinger Reach for a file, not both.
  - Split test: a second heading and intro for a file's own page; `$downloadPage['variant']` names the variant shown and the report says which one leads and whether the gap is beyond chance. Pages with a test must not be cached as a whole.
  - Origin: contacts keep source (`utm_source` or the referring website), campaign and entry page, so the report shows which post or campaign brings contacts. No cookies, no visitor profile.
  - Diagram: a funnel is a graph of steps (sources, lead magnet, opt-in page, confirmation e-mail, thank-you page with offer, goal, follow-up e-mails). `GET /api/v1/admin/funnels` lists every funnel with steps, connections and how many people of each source reached each step; `POST /api/v1/admin/funnels/{id}` saves a diagram into the file's page texts, next step and series. Sources are campaign links (`utm_source`) or pages of the website and are counted on their own; the form view now sends its origin. The contact list and the CSV export show origin, next step, booking, follow-up e-mails and unsubscribed contacts.
- The funnel diagram moves and zooms: the wheel and a drag on free space move the view, Ctrl or Cmd with the wheel zooms, text labels on the diagram step the zoom, fit all steps ("Einpassen") and switch to full screen ("Vollbild"), where the diagram is the whole page.
- Docker setup for development and tests (`compose.yaml`): app on Apache, MariaDB, Mailpit as SMTP server, a service that runs `vizyon mail:send` every minute and the media worker. It serves an example website (`docker/site/`) with two lead magnets and their funnels, set up by `docker/site/seed.php`. See [DOCKER.md](docs/DOCKER.md).
- Test doubles under `src/Testing/` (`Vizyon\Testing`): fake mail transport, fake Reach, memory session, fixed clock, stubs of the website read API, an in-memory database and an isolated test app. See [TESTING.md](docs/TESTING.md).
- Additive migrations `Version20261228090000` and `Version20261230090000` (columns in `cms_download_offers` and `cms_download_leads`, new tables `cms_download_funnel_days` and `cms_funnels`). Run `vendor/bin/vizyon migrations migrate`, then `composer assets` in the website. Websites that copied `templates/website/download-confirm.php` add `<div data-download="next" hidden></div>` to it.

## 1.8.1

- Posts keep the date of their first publication: `publishedAt` no longer moves when a published post is changed, or hidden and shown again, so the date on the website stays and a changed post does not jump to the top of the blog. The last change is the new field `updatedAt` in the published post documents; the sitemap uses it as `<lastmod>`. Dates of posts changed before this version stay at their last change. See [BLOG.md](docs/BLOG.md). No migration.
- The lock file updates slim/slim to 4.16.3 (GHSA-h797-3cr3-pc3x, GHSA-jjw6-p6v3-7mc7: denial of service through XML request bodies) and slim/psr7 to 1.9.0 (GHSA-v5c2-ff5f-p98x: nested uploads). Update them in the website too: `composer update vizyon/core --with-all-dependencies`.

## 1.8.0

- Code in posts: the blog editor has "Code" for code in the text and a list "Codeblock" for blocks of code, without a language or in Bash, CSS, Dart, HTML, Java, JavaScript, JSON, Kotlin, PHP, Python, SQL, Swift, TypeScript or YAML. Inside a block the list changes the language of the whole block. `RichTextRenderer` turns them into `<code>` and `<pre class="post-code" data-language="PHP"><code class="language-php">`, keeping spaces, tabs and empty lines; the website styles them. The API accepts `{"code": true}` and `{"code-block": "php"}` (or `"plain"`, `true`) in `bodyDelta`. See [BLOG.md](docs/BLOG.md). No migration; run `composer assets` in the website.

## 1.7.0

- Own pages for downloads: every file can get a landing page of its own at a path chosen in the dashboard (section "Eigene Seite": path, small heading, heading, intro, "Das steckt drin" points, a note, page title and description for search engines). The page appears while the file is published and the page is switched on, in the file's language, after the website's configured pages and posts; a trailing slash redirects. Paths of the CMS, of pages and posts, and paths of another file of the same language are refused. Download pages are listed in `sitemap.xml`. The website renders them with its own template `templates/website/download-page.php` (variable `$downloadPage`); without it there are no download pages and the dashboard says so. See [DOWNLOADS.md](docs/FUNNELS.md#eigene-seite).
- Download fields for posts and sections: a text field with `"validation": {"format": "download"}` becomes a list of the download files in the editor instead of a field for the ID. The value stays the file's ID, so templates that read it keep working. New `GET /api/v1/admin/downloads/choices` (rights `managePosts` or `manageWebsite`). See [DOWNLOADS.md](docs/DOWNLOADS.md#download-in-beitragen-und-abschnitten).
- Additive migration `Version20261217090000` (columns `pagePath` and `page`, index `cms_download_offer_page` in `cms_download_offers`). Run `vendor/bin/vizyon migrations migrate`, then `composer assets` in the website.

## 1.6.2

- Tags per download reach Hostinger Reach again: Reach names a tag `value` in its answer, Vizyon only looked for `name`, so every transfer of a contact with tags paused with „Reach hat den Tag … nicht angelegt.“ Both names are accepted now. Also updates slim/slim to 4.16.1 for advisory GHSA-w62v-rcw8-mxvw (method override; Vizyon does not use it). No migration.

## 1.6.1

- Download times are read as UTC: the contact list and the CSV export showed request, confirmation and download times an hour early on servers whose PHP time zone is not UTC (e.g. Europe/Berlin), and confirmation links stopped working an hour before their expiry. The created and changed times of offers are fixed the same way. Stored data stays as it is. No migration.

## 1.6.0

- New command `vizyon content:import [--page=SEITE] [--user=BENUTZER] [--apply]`: brings a website's starting content from `content/<seite>.<sprache>.json` into the CMS. It fills only empty sections, an empty title and empty SEO fields, so content edited in the CMS is never overwritten and a second run changes nothing. The files hold plain values; lists and nested lists get their instance IDs from Vizyon, and images or videos are given as `{"file": "pfad", "alt": "…"}` and are optimized like uploads. Every save goes through the dashboard's validation and is public at once. Without `--apply` it is a dry run. Runs without a password and without HTTP, like the migrations. See [CONTENT.md](docs/CONTENT.md#startinhalte-importieren). No migration.

## 1.5.0

- Editable e-mail texts: administrators edit subject and text of the appointment and download e-mails under "Allgemein → E-Mail-Texte", in German and English (other website languages use English), with placeholders such as `{name}`, `{service}`, `{date}`, `{title}`. Facts, links and the calendar file stay automatic; an empty field uses the default. API: `GET`/`POST /api/v1/admin/settings/mail-texts`. See [docs/MAIL-TEXTS.md](docs/MAIL-TEXTS.md).
- The German default texts of the booking e-mails now address visitors informally ("Hallo {name}, dein Termin ist bestätigt."), like the download e-mails. Installations that prefer the formal address change it under "E-Mail-Texte".
- The download e-mail shows the link expiry in the website's time zone instead of UTC.
- Additive migration `Version20261216090000` (column `mail_texts` in `cms_website_settings`). Republish the CMS assets.

## 1.4.2

- Error details are switched by `APP_ENV` instead of `APP_DEBUG`: only `APP_ENV=development` shows them; no or any other value counts as production. `APP_DEBUG` has no effect any more: replace `APP_DEBUG=true` with `APP_ENV=development` in local `.env` files and drop `APP_DEBUG` everywhere else. No migration.

## 1.4.1

- The post list of a blog shows moderators how many comments of each post wait for approval ("2 Kommentare warten"). `GET /api/v1/posts` returns `pendingComments` per post (`null` without the moderation right). No migration.
- Downloads: a newsletter exchange can sign up by the button alone ("Anmelden per Button, ohne Häkchen" in the file form). The website form is then the address and a "Kostenlos anfordern" button side by side, with the sign-up text, the privacy notice and the privacy link small below (`.download-offer-terms`); submitting signs up, confirmed as before through the e-mail link. Public offers carry `signUpByButton`; admin API: optional `signUpByButton`. Migration `Version20261215090000`; run `vendor/bin/vizyon migrations migrate`, then `composer assets` in the website. See [DOWNLOADS.md](docs/FUNNELS.md#anmelden-per-button).
- New command `vizyon content:prune [--apply]`: after a field is removed from `config/cms.json`, it removes the field's stored page section values (also inside containers), so the section can be saved again instead of failing with `content_config_changed`. Without `--apply` it only lists what it would remove. Values that reference media are kept and reported. See [CONTENT.md](docs/CONTENT.md#felder-entfernen).
- The appointment cancel page (`/appointments/cancel`) and the download confirm page (`/downloads/confirm`) no longer fail with 500 on websites with their own template directory: pages the core ships under `templates/website/` fall back to the core when the website does not override them. No migration.
- Appointments: the location of an appointment type is no longer public. `GET /api/v1/appointments/services`, the website widget and `Vizyon\Api\PublishedAppointments::services()` leave it out, so it can hold a meeting link. It still reaches people who booked: in the booking response, confirmation, reminder, `.ics` file and cancel page, and in the operator's calendar subscription. Websites that showed `location` from `services()` must drop it. No migration.
- "Visuell bearbeiten" outlines the whole text when a template splits it into several elements, such as one `<span>` per word; before, only the first word was outlined. Text values now carry an invisible end marker in the visual render as well. No migration.

## 1.4.0

- Downloads (lead magnets): a new CMS area "Downloads" for administrators uploads files and publishes them per file as free, against a confirmed e-mail address (double opt-in, link valid 7 days) or in exchange for a newsletter sign-up. Websites embed the widget (`templates/website/downloads.php`, `js/downloads/public.js`) or use the public API under `/api/v1/downloads`; the link e-mail leads to `/downloads/confirm#<token>`. Contacts with consent texts and timestamps are listed, filtered, exported as CSV and deleted in the dashboard. See [DOWNLOADS.md](docs/DOWNLOADS.md). Migration `Version20261211090000` adds `cms_download_offers` and `cms_download_leads`.
- Downloads: newsletter exchange ("Gegen Newsletter-Anmeldung"): the sign-up is the one required checkbox, the privacy notice is plain text and the link e-mail names the sign-up. Confirmed contacts with newsletter consent go to Hostinger Reach through `vizyon mail:send` when `REACH_API_TOKEN` is set (optional `REACH_PROFILE_UUID`, `REACH_TAG_UUIDS`); a paused transfer is retried. Vizyon sends only lead-magnet and appointment e-mails, Reach sends the newsletter. Migration `Version20261212090000` adds `newsletterExchange` and the Reach transfer state.
- New dashboard area "Blogs": every blog the account may open with post counts, pending comments and the latest change, plus recently edited posts (`GET /api/v1/blogs/overview`).
- Dashboard areas keep the previous view on screen until the next one is ready and show loading notices only after 300 ms; content, blog and general views slide in the direction of navigation.
- Popups, downloads, appointments and statistics accept user-bound API tokens with the owner's group rights. See [API-TOKENS.md](docs/API-TOKENS.md).
- Downloads: optional preview image per file (cover or first page). Upload it in the file form with an alt text; Vizyon optimizes it to WebP and the website widget shows it above the title with width and height. A new image replaces the old one, "Bild entfernen" removes it, and replaced, removed or deleted previews are deleted with their files. Admin API: multipart field `preview`, optional `previewAlt` and `removePreview`; public offers carry `preview` (`path`, `width`, `height`, `alt`) or `null`. Migration `Version20261214090000`; run `vendor/bin/vizyon migrations migrate`, then `composer assets` in the website. See [DOWNLOADS.md](docs/DOWNLOADS.md#vorschaubild).
- Downloads: tags in Hostinger Reach per file. In the file form, "Tags in Hostinger Reach" takes up to 5 names (comma-separated, 50 characters each); confirmed newsletter contacts of that file get them in addition to `REACH_TAG_UUIDS`. Vizyon finds or creates the tags by name in the Reach profile, so `REACH_PROFILE_UUID` is required for them; without it the dashboard warns and `vizyon mail:send` pauses at the first tagged contact. Admin API: optional `reachTags` (list of names). Migration `Version20261213090000` adds the column; run `vendor/bin/vizyon migrations migrate`. See [DOWNLOADS.md](docs/FUNNELS.md#tags-pro-datei).
- Appointments: a weekly plan replaces opening hours, exceptions, slot interval, buffers and staff. In the new "Wochenplan" tab the operator adds fixed slots (weekday, start, appointment type) and blocks whole dates or single slots on a date; only these slots are bookable, each date once. Slots of one weekday must not overlap, also across types. Notifications go to the new "E-Mail für Benachrichtigungen" setting (falls back to `MAIL_FROM`). One calendar subscription for all bookings now sits in "Einstellungen"; existing staff addresses stop working. Bookings can no longer be reassigned. Migrations `Version20261211100000` and `Version20261211110000` drop the staff, absence, opening-hour and exception tables and are irreversible: back up first, then add the weekly plan again after migrating.
- E-mail outbox with SMTP via PHPMailer: e-mails are queued with the caller's data and sent right after commit; `vizyon mail:send` (cron, every minute) retries after 1, 5, 15 and 60 minutes and gives up after five attempts. Configure `MAIL_SMTP_*`, `MAIL_FROM` and `MAIL_FROM_NAME` in `.env`. Migration `Version20261206090000` adds `cms_mail_outbox`.
- `cms.json` accepts `"appointments": { "enabled": true }`; new permission `manageAppointments` for administrators and editors. See [APPOINTMENTS.md](docs/APPOINTMENTS.md).
- New CMS area "Termine" (when enabled in `cms.json`, for administrators and editors): shared weekly opening hours, dated exceptions, appointment types with names per website language, staff members with offered types, optional CMS account link, daily limit and absences. Migration `Version20261207090000` adds the `appointment_*` tables; run `vendor/bin/vizyon migrations migrate`.
- Appointment booking: visitors book free slots through the website widget (`templates/website/appointments.php`, `css/appointment-booking.css`, `js/appointments/public.js`) or the sessionless API under `/api/v1/appointments`. Vizyon assigns the free staff member with the fewest bookings that day; parallel bookings never share a place. Visitor and staff receive e-mails with `.ics`; visitors cancel via `/appointments/cancel#<token>` until 24 hours before. The new "Buchungen" tab (now the default of "Termine") lists bookings per day and cancels, marks no-shows, reassigns and keeps internal notes. Cancel links need `WEBSITE_ORIGIN`. Migration `Version20261208090000` adds `appointment_booking`. PHP websites read bookable types via `Vizyon\Api\PublishedAppointments`.
- Appointments, stage 4: a new "Einstellungen" tab sets the cancel deadline (default 24 h), reminder time (default 48 h, 0 = off), retention (default 6 months) and open bookings per e-mail address (default 3). `vizyon mail:send` now also sends reminders with the cancel link and anonymizes bookings after the retention period, including their sent e-mails; other features can add work there through `MailTask` (container tag `mail.tasks`). Staff can cancel with a reason that goes to the visitor. Bookings show as list, week or month. "Statistik" adds booking counts, no-show and cancellation rates per appointment type. Cancel tokens now derive from a private key in `var/secrets/appointment-cancel-key`: back it up with the installation. Migration `Version20261209090000` adds `appointment_settings` and four booking columns.
- Appointments, stage 5: calendar subscription per staff member, one way (Vizyon to Google Calendar, Outlook or Apple Calendar), without app registration or OAuth. In the staff detail, "Adresse erstellen" makes a secret `…/api/v1/appointments/feeds/<token>.ics` address (needs `WEBSITE_ORIGIN`); it lists confirmed bookings with type, time, location and visitor name, no contact data. A new address replaces the old one at once. Google refreshes subscribed calendars only every few hours. Migration `Version20261210090000` adds `appointment_staff_feed`.

## 1.3.0

- Blog posts take images inside the text, like Medium: toolbar button, "+" on an empty line, drag and drop or paste; caption, optional alt text and two widths (text, wide). Images upload with the post and render as `<figure class="post-image">` in `bodyHtml`. Websites style `.post-image` and `.post-image-wide`. No migration. See [BLOG.md](docs/BLOG.md#bilder-im-beitragstext).

## 1.2.2

- "SEO-Titelvorlage" is removed from General SEO. The head title is the page's SEO title, else its page title, else the default title from "Titel und Favicon". Stored templates are ignored and dropped on the next save. No migration.

## 1.2.1

- The CMS Content Security Policy no longer allows inline styles (`style-src 'self'`). The Starter's `config/security.php` drops `'unsafe-inline'` as well; websites with `style="…"` or `<style>` must move that CSS into stylesheets or extend their policy.
- `Strict-Transport-Security: max-age=31536000` is also sent behind a TLS-terminating proxy that sets `X-Forwarded-Proto: https`.
- No migration.

## 1.2.0

- "Sichtbarkeit" of a content page opens its own page (`#content/<page>/visibility`) like page title and SEO, with status, explanation and Anzeigen/Ausblenden.
- The visual editor's mobile view takes preset widths (360 to 1024 px) or any width via a drag handle, also operable by keyboard. The browser remembers the width.
- No migration.

## 1.1.0

- Administrators can publish and withdraw a Markdown document at `/llms.txt` from General settings. Existing installations must run the additive migration.
- "Visuell bearbeiten" opens a page as the website renders it. Editable values are outlined on hover; a click shows that field beside the page, typing updates a private preview, and saving takes the section live. Text, links, media, `value()`, numbers and dates are detected without template changes. Desktop only. See [VISUAL-EDITOR.md](docs/VISUAL-EDITOR.md).
- Previews of hidden pages start from the saved editing state instead of template fallbacks.
- Every General setting that writes head output shows its HTML tags: default title, favicon, JSON-LD fields, social profiles and supported languages.
- Switching dashboard areas no longer shifts the layout, and loading notices appear only after one second.

## 1.0.0

- Vizyon CMS manages multilingual pages, blog posts, popup campaigns, media, SEO, and website settings. Saving makes changes visible directly on the website. Editors can preview unsaved changes before saving.
- The dashboard and external clients share the blog, post, and moderation endpoints under `/api/v1/blogs` and `/api/v1/posts`. Dashboard writes use sessions and CSRF protection. External clients use bearer tokens. See [BLOG-API.md](docs/BLOG-API.md).
- Website templates read published content through `CmsReader` and the `$content` and `$postContent` views. The `$dates` formatter uses the website's date, time, and time zone settings.
- Public comments support direct publication or moderation per post. The visitor form fetches a CSRF token before submitting.
- The automatic sitemap lists indexable pages and published blog posts. The public robots.txt includes a sitemap link when available.
- Website projects can configure HTTP security headers in `config/security.php`. The Starter provides a Content Security Policy and a Permissions Policy.

See the [release runbook](docs/RELEASE.md) for installation, deployment, and restore instructions.
