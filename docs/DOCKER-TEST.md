# Lokale Docker-Testinstanz mit HTTPS

Die Compose-Installation verwendet Caddy 2 als TLS-Reverse-Proxy, PHP 8.4 mit
Apache, MariaDB 11.4 und einen Medien-Worker. Die vorgesehene Adresse ist
`https://localhost:8443`. Nur der Proxy veröffentlicht einen Port,
gebunden an `127.0.0.1`; PHP und Datenbank liegen im internen Docker-Netz.
Vorhandene Installationen und die MariaDB des Hosts werden nicht verwendet.

## Start und Einrichtung

Die lokale `deploy/docker/.env` enthält zufällig generierte DB-Zugangsdaten und
ist Git-ignoriert (`0600`). Für einen neuen Checkout `.env.example` kopieren und
beide Passwort-Platzhalter sowie das Passwort in `DATABASE_WRITE_URL` ersetzen.
`AUTH_COOKIE_SECURE=true` und eine eigene Session-Cookie-Bezeichnung bleiben gesetzt.
`DATABASE_READ_URL` kann leer bleiben: Der Core verwendet trotzdem eine separate,
datenbankseitig schreibgeschützte Leseverbindung.

```sh
cd deploy/docker
docker compose up -d --build
docker compose ps
```

Danach `https://localhost:8443/admin/register` öffnen und den ersten Administrator
anlegen. Es wird kein Admin-Passwort vorgegeben. Erst diese Registrierung führt
die Doctrine-Migrationen aus. Der vorgeschlagene Tabellenpräfix `docker_` ist
editierbar. Anschließend unter „Allgemein“ die Website-Sprache aktivieren;
bis dahin kann die öffentliche Startseite 404 liefern. Die Beispiel-Config bietet
`home` und ein Blog-Thema `journal` für CMS-/API-Tests.

Der Worker wartet auf die CMS-Tabellen und startet anschließend die normale
Videoverarbeitung. Ein Neustart führt keine Migrationen oder Datenlöschungen aus.

## Zertifikat

Caddy erstellt eine eigene lokale CA und speichert sie im Docker-Volume. Sie ist
nicht automatisch auf dem Mac vertrauenswürdig. Nur das öffentliche Root-Zertifikat
exportieren; private CA-Schlüssel bleiben im Volume:

```sh
mkdir -p var/docker-certs
docker compose --env-file deploy/docker/.env -f deploy/docker/compose.yaml \
  cp proxy:/data/caddy/pki/authorities/local/root.crt var/docker-certs/root.crt
curl --cacert var/docker-certs/root.crt https://localhost:8443/health
bash deploy/docker/smoke.sh
```

Diese Befehle werden vom Repository-Root ausgeführt. Für einen warnungsfreien
Browser kann das Zertifikat manuell in der macOS-Schlüsselbundverwaltung importiert
und als vertrauenswürdig markiert werden. Das verändert den Zertifikatsspeicher
des Macs; der Deployment-Vorgang führt diesen Schritt nicht automatisch aus.
Siehe [Caddy: Local HTTPS](https://caddyserver.com/docs/automatic-https#local-https).

Apache erkennt die Verbindung hinter dem TLS-Proxy ausdrücklich als HTTPS. Der
Backend-Port wird nicht veröffentlicht; fremde Forwarding-Header werden nicht als
Vertrauensgrundlage verwendet. OrbStack kann Container trotzdem über eigene
Hostnamen wie `app.vizyon-test.orb.local` bereitstellen. Apache leitet diese
Backend-Adressen unter Beibehaltung von Pfad und Query auf `https://localhost:8443`
weiter, bevor eine Session entsteht. Nicht direkt per HTTP registrieren: Der
Browser akzeptiert dort das bewusst gesetzte Secure-Cookie nicht.
CMS-Seiten behalten `no-store` und ihre `noindex`-
Meta-Tags. Die öffentliche Website verwendet ihre regulären Cache-/SEO-Regeln.

## Betrieb und Daten

### Zugriff aus novooa in einem anderen Docker-Netz

Die API-Basisadresse im Fremdsystem lautet
`https://host.docker.internal:8443/api/v1/integration`, nicht `localhost`.
Caddy stellt auch für diesen Host ein Zertifikat aus und verwendet intern den
kanonischen Apache-Host. Die Docker-Netzwerke bleiben getrennt. Der Hostname muss
im aufrufenden Container auf den Docker-Host zeigen; novooa konfiguriert dafür
bereits `host.docker.internal:host-gateway`.

Nach dem oben beschriebenen CA-Export die novooa-Runtime mit der zusätzlichen
Override-Datei starten (Pfade gegebenenfalls anpassen):

```sh
VIZYON_CA_FILE=/Users/arif/Projects/vizyon/var/docker-certs/root.crt \
docker compose -f /Users/arif/Projects/syscat2/docker-compose.local.yaml \
  -f /Users/arif/Projects/vizyon/deploy/docker/novooa.override.yaml \
  up -d --no-deps --no-build runtime
```

Das öffentliche Zertifikat wird schreibgeschützt eingebunden. Node vertraut ihm
über `NODE_EXTRA_CA_CERTS`; Zertifikatsprüfung und reguläre Root-CAs bleiben aktiv.
Die Override-Datei bei späteren Neuerstellungen der Runtime ebenfalls angeben.
Der Verbindungstest benötigt keinen echten API-Token und verändert keine Daten:

```sh
docker exec -i novooa-local-runtime-1 node --input-type=module \
  < deploy/docker/smoke-integration.mjs
```

Nach Erneuerung der lokalen CA das Zertifikat neu exportieren und die Runtime
neu starten. API-Tokens weiterhin über novooas Verbindungsverwaltung hinterlegen,
nicht in Compose-Dateien. Für Linux-Installationen muss zusätzlich geprüft werden,
ob die Host-Port-Bindung aus dem Container erreichbar ist; die lokale OrbStack-
Installation wurde damit getestet.

```sh
cd deploy/docker
docker compose logs --tail=50 app worker proxy
docker compose stop
docker compose start
docker compose up -d --build
```

Der letzte Befehl übernimmt neue Quellcodeänderungen ins Image. Laufzeitdaten
werden nicht aus dem Host-Projekt kopiert. Eigene Volumes speichern Datenbank,
Medien/Pepper/Routing und TLS-Zertifikate. `docker compose down` entfernt Container
und Netzwerk, lässt diese Volumes aber bestehen. **Kein `down -v` verwenden**, wenn
die Testdaten und der Pepper erhalten bleiben sollen. Für ein Backup gehören
Datenbank und das gesamte `cms_data`-Volume zusammen.

Die Testadresse ist nicht öffentlich erreichbar. Für einen öffentlichen Betrieb
sind eine Domain, öffentliche Erreichbarkeit sowie ein angepasstes TLS-/Proxy-
Deployment erforderlich; die lokale CA ist kein öffentlich vertrauenswürdiges Zertifikat.
