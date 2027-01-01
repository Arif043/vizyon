# Verkaufs-Funnel

Die vierte Art Funnel neben [Lead-Magnet, Newsletter-Anmeldung](FUNNELS.md) und [Bewerbung](APPLICATIONS.md).
Logik in `src/Feature/Sale/`, Zahlung in `src/Feature/Payment/`, Migration `Version20270104090000`.

## Kette

Quellen → Aufhänger → Verkaufsseite → Bestellung (mit Zusatzangebot als Häkchen) → Upsell → Downsell (nur nach
„Nein danke“) → Dankeseite → Bestellungen → Follow-up → Danach.

- **Anlegen:** „Neuer Funnel“ → „Verkauf“ (`#funnels/new/sale`, API: `sale: true` beim Anlegen). Die Art lässt sich nicht ändern.
- **Produkte:** Name, Beschreibung, Preis (EUR, in Cent gespeichert), Steuerhinweis, optional die Datei eines Downloads.
  Ein Produkt, das in einem Funnel steckt, lässt sich nicht löschen. Bestellungen behalten ihre Positionen.
- **Verkaufsseite:** eingebaut unter `/buy/<id>` oder eine Seite aus „Inhalt“ im Schritt `optin`
  (`templates/website/funnel-step.php` zeigt Aufhänger und „Jetzt bestellen“).
- **Bestellmaske** `/order/<id>`, **Upsell**, **Downsell** und **Dankeseite** sind eingebaute Seiten.
- **Dankeseite:** gekaufte Positionen, Dateien, Text und der nächste Schritt des Funnels (Ziel oder anderer Funnel).

## Zahlung

Schnittstelle `PaymentGateway`, Adapter `StripeCheckout` (gehostete Bezahlseite, HTTP direkt, keine Kartendaten in Vizyon).

1. `.env`: `STRIPE_SECRET_KEY` und `STRIPE_WEBHOOK_SECRET`.
2. Bei Stripe einen Webhook-Endpunkt `https://<domain><base>/api/v1/payments/webhook` anlegen mit
   `checkout.session.completed`, `checkout.session.async_payment_succeeded` und `charge.refunded`.
3. Zuerst mit Testschlüsseln prüfen. `WEBSITE_ORIGIN` muss gesetzt sein.

Bezahlt ist eine Bestellung nur durch ein signiertes Webhook-Ereignis, dessen Betrag und Währung passen. Die
Rückkehrseite wartet darauf und bestätigt selbst nichts. Wiederholte Ereignisse ändern nichts.

**Testmodus ohne Anbieter:** Ohne `STRIPE_SECRET_KEY` und nur mit `APP_ENV=development` ersetzt eine deutlich
gekennzeichnete Testseite die Bezahlseite (`FakePaymentGateway`). In Produktion ist ohne Schlüssel keine Bestellung möglich.
Eine Entwicklungsinstanz darf deshalb nicht öffentlich erreichbar sein.

## Einwilligungen und E-Mails

- Käufer werden Kontakte des Funnels. Bestellbestätigung (`sale.confirm`) und Benachrichtigung (`sale.notify`)
  brauchen keine Einwilligung; Texte unter „E-Mails → Systemtexte“.
- Follow-up und „Danach“ gehen nur an Käufer, die das freiwillige Newsletter-Häkchen gesetzt **und** ihre Adresse
  über den Link bestätigt haben.
- Wer nicht bezahlt, wird kein Kontakt; es gibt keine Erinnerung an abgebrochene Bestellungen.

## Zahlen

| Schritt | Zähler | Richtwert (DotCom Secrets) |
| --- | --- | --- |
| Verkaufsseite | Käufe ÷ Aufrufe | 1–5 % |
| Bestellmaske | Käufe ÷ Aufrufe der Bestellmaske | 10–15 % |
| Zusatzangebot | mit Häkchen ÷ Käufe | 20 % |
| Upsell, Downsell | angenommen ÷ gesehen | 3–15 % |

Im [Ergebnis](FUNNELS.md#kosten-und-umsatz) zählt echter Umsatz: bezahlte Beträge abzüglich Erstattungen am Zahltag;
ein Kunde ist eine bezahlte, nicht voll erstattete Erstbestellung.

## Das musst du selbst klären

Vizyon stellt Felder bereit und prüft nicht, ob sie rechtlich genügen.

- **Rechnungen:** Vizyon schreibt keine. Die Bestellbestätigung ist keine Rechnung.
- **Umsatzsteuer:** Preise sind Endpreise; der Steuerhinweis ist freier Text. Satz, Ausweis, Ausland und
  Kleinunternehmerregelung klärst du selbst.
- **Widerruf:** Belehrung, Text des Häkchens zum Erlöschen bei digitalen Inhalten und Abwicklung.
- **Pflichtangaben:** AGB, Datenschutz, Impressum, Angaben auf der Bestellseite und die Button-Beschriftung
  (Standard „Zahlungspflichtig bestellen“).
- **Zahlungsanbieter:** Vertrag, Auftragsverarbeitung, Datenschutzhinweis.
- **Aufbewahrung:** Bestellungen bleiben gespeichert, auch wenn der Funnel gelöscht wird. Es gibt keine
  Löschfunktion für Bestellungen.

## Grenzen

- Kein 1-Klick-Kauf: Upsell und Downsell sind je eine neue Bezahlung auf der Seite des Anbieters.
- Nur Einmalzahlungen in EUR; keine Gutscheine, Mengen, Versandadressen oder Abos.
- Erstattungen machst du beim Anbieter; Vizyon zeigt sie nur an. Der Zugang zu Dateien endet nur bei voller Erstattung.
- Upsell, Downsell und Dankeseite verwenden keine Seiten aus „Inhalt“.
- „Inhalte“ als Lieferung sind nur Dateien (oder ein Link im Text der Dankeseite).

## API

| Methode und Pfad | Zweck |
| --- | --- |
| `GET /buy/{id}` | eingebaute Verkaufsseite |
| `GET`, `POST /order/{id}` | Bestellmaske; `POST` (Formular) leitet zur Bezahlseite |
| `GET /order/{token}/next`, `/thanks`, `/file/{n}` | Rückkehr, Dankeseite, Datei |
| `GET`, `POST /order/{token}/upsell`, `/downsell` | Angebot und Antwort (`answer` = `yes` oder `no`) |
| `POST /api/v1/payments/webhook` | Ereignisse des Anbieters, Kopfzeile `Stripe-Signature` |
| `GET /api/v1/admin/sales/orders?funnel={id}` und `/export` | Bestellungen und CSV |
| `POST /api/v1/admin/sales/products[/{nr}[/delete]]` | Produkte (`name`, `price` in Euro, `taxNote`, `description`, `fileFunnel`); Sitzung und CSRF |

Texte und Produkte je Schritt speichert `POST /api/v1/admin/funnels/{id}` optional als `sale`; Fehler unter `sale.*`.
