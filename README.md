# SHOP2LASER

**Open-Source-Software für die automatisierte Vorbereitung personalisierter Laseraufträge.**

[Deutsch](#deutsch) · [English (US)](#english-us)

---

## Deutsch

### Was ist SHOP2LASER?

SHOP2LASER verbindet Bestellungen, Produktvorlagen und die Laserproduktion in einem durchgängigen Workflow. Die webbasierte Anwendung übernimmt personalisierte Auftragsdaten aus Shops, ERP-Systemen oder der eigenen API, ordnet sie den passenden Produkten zu und erzeugt daraus produktionsfertige Dateien.

Der typische Ablauf ist:

```text
Shop / ERP / API → Bestellung → Produktvorlage → Raster → Produktionsauftrag → SVG / PDF / PRN
```

SHOP2LASER richtet sich an Werkstätten, Händler, Hersteller und Maker, die individualisierte Produkte gravieren oder schneiden. Wiederkehrende Arbeitsschritte werden standardisiert, Personalisierungsfehler reduziert und mehrere Bestellungen lassen sich effizient für die Produktion zusammenfassen.

Das Projekt ist inzwischen Open Source. Du kannst den Quellcode selbst betreiben, prüfen, anpassen und – im Rahmen der für dieses Repository geltenden Lizenz – weiterentwickeln.

> SHOP2LASER ersetzt weder die sicherheitsgerechte Bedienung des Lasers noch die abschließende Kontrolle in der jeweiligen Lasersoftware. Leistung, Geschwindigkeit, Fokus, Materialeignung und weitere Maschinenparameter müssen von qualifizierten Anwendern geprüft werden.

### Was kann ich mit SHOP2LASER machen?

| Bereich | Möglichkeiten |
| --- | --- |
| Produkte | Wiederverwendbare Produktvorlagen mit Abmessungen, Seiten, Notizen und Zuordnungen zu externen Artikelnummern anlegen |
| Personalisierung | Texte, Bilder, kombinierte Text-Bild-Elemente, Slots und bereits personalisierte SVG-Inhalte verwalten |
| Medien | Eigene Schriften, Bilder und Produktionsfarben zentral hinterlegen |
| Verkaufskanäle | Produkte und Bestellungen unter anderem aus Amazon, Etsy, Shopify und Vario übernehmen |
| ERP und Dateiimport | JTL-Wawi sowie ZIP-/Dateiimporte über FTPS oder WebDAV anbinden |
| Eigene Integrationen | Bestellungen über eine token-geschützte JSON-API importieren und vor dem Import validieren |
| Laser | Mehrere Lasermaschinen mit Hersteller, Modell, Arbeitsfläche und Exportziel verwalten |
| Raster | Wiederverwendbare Produktionsraster mit Reihen, Spalten, Abständen, Rändern und Produktausrichtung erstellen |
| Vorrichtungen | Jigs als Vorschau erzeugen und als SVG oder – bei eingerichteter Epilog-Anbindung – als PRN ausgeben |
| Produktionsaufträge | Bestellpositionen bündeln, automatisch auf mehrere Aufträge aufteilen und den Bearbeitungsstatus verfolgen |
| Ausgabe | Ein- oder mehrseitige Laser-SVGs, ZIP-Archive und PDF-Laufzettel erzeugen |
| Automatisierung | Produkt- und Bestellimporte, Task-Erstellung und Dateiübertragung über Messenger-Worker und geplante Jobs automatisieren |
| Sicherheit | Benutzerrollen, API-Tokens, verschlüsselte Zugangsdaten, Zwei-Faktor-Anmeldung und WebAuthn/Passkeys nutzen |

Die Standardausgabe als SVG lässt sich anschließend beispielsweise in LightBurn oder einer anderen SVG-fähigen Lasersoftware weiterverarbeiten. Für Epilog-Geräte enthält das Projekt zusätzlich eine PRN-Integration; dafür wird ein separat eingerichteter Epilog-Runner benötigt.

### Laser-Kompatibilität und EPILOG-Integration

SHOP2LASER ist besonders für Produktionsumgebungen mit **Ruida-Controllern**, **EPILOG-Lasern** und ausgewählten **xTool-Geräten** geeignet:

- **Ruida:** SVG-basierter Workflow, typischerweise über LightBurn oder RDWorks. Arbeitsfläche, Ursprung und Exportpfad lassen sich in SHOP2LASER konfigurieren.
- **EPILOG:** Zusätzlich zur SVG-Ausgabe ist eine direkte PRN-Erzeugung über einen separat betriebenen EPILOG-Runner vorgesehen. Je nach Modell werden unterschiedliche Generatoren für aktuelle Processes-, Fusion-, G2- und Legacy-Geräte verwendet.
- **xTool:** D1, D1 Pro, P2, M1 und S1 sind als Geräteprofile hinterlegt. Die Verwendung erfolgt teilweise über SVG- beziehungsweise Batch-Workflows und muss mit der eingesetzten xTool-Software und Firmware geprüft werden.

Das SHOP2LASER-Team arbeitet im EPILOG-Umfeld als **Integrationspartner für klar abgegrenzte, in sich abgeschlossene Einzelprojekte**. Dazu können die Analyse des Produktionsablaufs, die Einrichtung von SHOP2LASER und EPILOG-Runner, die modellspezifische Konfiguration sowie Tests und Abnahme mit der konkreten Maschine gehören. Umfang und Vergütung werden für jedes Projekt separat vereinbart; daraus ergibt sich keine pauschale Freigabe oder Funktionsgarantie für jedes Gerät einer Modellreihe.

#### Im System hinterlegte Laser und Controller

Die folgende Liste entspricht den aktuell in SHOP2LASER auswählbaren Profilen. Ein vorhandenes Profil bedeutet, dass Hersteller, Modell und Arbeitsfläche im System hinterlegt sind. Es ist nicht automatisch ein Nachweis für eine vollständig getestete Direktanbindung jeder Hardware- und Firmwarevariante.

- **Ruida:** Standardprofil für Ruida-Controller
- **EPILOG – vollständiges Print-API-Profil:** Fusion Pro 24, Fusion Pro 32, Fusion Pro 36, Fusion Pro 48, Fusion Edge 12, Fusion Edge 24, Fusion Edge 36, Fusion Maker 12, Fusion Maker 24, Fusion Maker 36, G100 4x4 und G100 6x6
- **EPILOG – teilweise beziehungsweise modellspezifisch:** G2, Fusion 32 M2, Fusion 40 M2, Fusion 32, Fusion 32 FiberMark, Fusion 40, FiberMark 24, FiberMark 24 S2, Zing 16, Zing 24, Helix 24, Mini 18, Mini 24 und EXT 36
- **xTool:** D1, D1 Pro, P2, M1 und S1
- **OMTech:** K40 Plus, Polar Laser, Polar Plus, Turbo-535, Turbo-646, Turbo-756, Turbo-747, Turbo-758, Turbo-968, Max-750, Max-1060R, Max-1060, Max-1393, Max-1493, Max-1615, Pronto-40, Pronto-45, Pronto-60, Pronto-75, F-20, F-30, F-50, M-30, M-60 und FC-Series
- **Glowforge:** Basic, Pro und Aura
- **Trotec:** Speedy 100, Speedy 300 und Speedy 400
- **Universal Laser:** VLS2.30, VLS3.30 und VLS4.60
- **Boss Laser:** LS-1416, LS-1630 und LS-2436
- **Thunder Laser:** Nova 24, Nova 35 und Nova 51
- **Weitere Controller- und Geräteprofile:** CanCam, Cubiio 2, FabKit, Gerbil-STM, GRBL, GRBL-LPC, GRBL-M3, iLaser, JCZFiber, LinuxCNC, Marlin, Smoothieware, SnapMaker, TopWisdom und Trocen-AWC

Bei Ruida- und anderen SVG-basierten Systemen ist in der Regel die Dateikompatibilität entscheidend. Bei EPILOG umfasst die Integration zusätzlich maschinenspezifische Prozessdaten und die PRN-Ausgabe. Bei xTool hängt der nutzbare Automatisierungsgrad stärker von Modell, Softwareversion und gewünschtem Batch-Workflow ab.

### Videos und Anleitungen

Praxisvideos zu SHOP2LASER, Produkten, Verkaufskanälen und Produktionsabläufen findest du auf dem offiziellen YouTube-Kanal:

**[SHOP2LASER auf YouTube ansehen](https://www.youtube.com/@SHOP2LASER)**

### Wer kann mir bei der Einrichtung helfen?

Die ehemaligen Inhaber von SHOP2LASER stehen weiterhin für Einrichtung und Beratung zur Verfügung:

- **Erik Herbert:** [info@erikherbert.de](mailto:info@erikherbert.de)
- **Nico Fischer:** [info@fischernico.de](mailto:info@fischernico.de)

Mögliche Themen sind zum Beispiel:

- Installation und sicherer Produktivbetrieb
- Übernahme bestehender Produkt- und Auftragsdaten
- Anbindung von Amazon, Etsy, Shopify, Vario, JTL-Wawi oder eigenen Systemen
- Einrichtung von Produkten, Personalisierungsfeldern, Rastern und Lasern
- Epilog-Integration, Dateiübertragung und Produktionsautomatisierung
- Schulung, Fehleranalyse und individuelle Weiterentwicklung

Einrichtung und Beratung sind kostenpflichtige Leistungen auf Stundensatzbasis. Umfang, Verfügbarkeit und Stundensatz werden direkt mit Erik Herbert oder Nico Fischer vereinbart. Die Open-Source-Veröffentlichung beinhaltet keinen Anspruch auf kostenlose Einrichtung, individuellen Support oder den Betrieb einer Instanz.

### Wie kann ich SHOP2LASER selbst einrichten?

Die folgenden Schritte bilden eine lokale Entwicklungsinstallation ab. Für einen Produktivbetrieb brauchst du zusätzlich unter anderem TLS, Backups, Monitoring, dauerhaft laufende Worker, Cronjobs und ein abgestimmtes Secret-Management.

> **Stand 9. Dezember 2026:** Auf einem frischen Klon blockiert Composer 2.11 die Installation. Die in [composer.json](composer.json) festgelegten Symfony-7.2-Pakete sind von Sicherheitsmeldungen betroffen. Mit den Schritten ab der Installation der Abhängigkeiten kannst du fortfahren, sobald eine korrigierte Version verfügbar ist.

#### 1. Voraussetzungen

- PHP 8.2 oder neuer; PHP 8.4 wird empfohlen
- PHP-Erweiterungen: `ctype`, `dom`, `gd`, `iconv`, `pdo_mysql`, `xsl` und `zip`
- Composer
- MariaDB 11.4
- Node.js und npm
- Docker mit Docker Compose für die mitgelieferte lokale Datenbank, alternativ eine eigene MariaDB
- Symfony CLI für den komfortablen lokalen Webserver

Für das Node-Paket `canvas` werden native Bibliotheken benötigt. Unter macOS kannst du sie mit Homebrew installieren:

```bash
brew install pkg-config cairo pango libpng jpeg giflib librsvg pixman
```

#### 2. Öffentliches Repository klonen

Klone das Repository und wechsle anschließend in das Projektverzeichnis:

```bash
git clone https://github.com/shop2laserprojects/shop2laser_symfony.git
cd shop2laser_symfony
touch .env
```

#### 3. Datenbank starten

Die mitgelieferte Compose-Konfiguration startet MariaDB 11.4:

```bash
docker compose up -d db
docker compose ps
```

Starte Mailpit für die Bestätigungsmail des ersten Administrators. SMTP und Posteingang sind damit nur auf deinem Rechner erreichbar.

```bash
docker compose run -d --rm -p 127.0.0.1:1025:1025 -p 127.0.0.1:8025:8025 mailer
```

#### 4. Lokale Konfiguration anlegen

Symfony liest zuerst die in Schritt 2 angelegte `.env`. Speichere deine lokalen Einstellungen und Zugangsdaten in der von Git ignorierten Datei `.env.local`.

Ein minimales Beispiel für die mitgelieferte MariaDB:

```dotenv
APP_ENV=dev
APP_SECRET=replace-with-a-long-random-value
ENCRYPTION_KEY=replace-with-another-long-random-value

DATABASE_HOST=127.0.0.1
DATABASE_PORT=3306
DATABASE_NAME=shop2laser
DATABASE_USER=root
DATABASE_PASSWORD=root

MESSENGER_TRANSPORT_DSN=doctrine://default?auto_setup=0
MAILER_DSN=smtp://127.0.0.1:1025
LOCK_DSN=flock
HTTPS_ONLY=0
CORS_ALLOW_ORIGIN='^https?://(localhost|127\.0\.0\.1)(:[0-9]+)?$'

TEXT_TO_SVG_SERVER_URL=http://127.0.0.1:3000
EPILOG_SERVER_URL=http://127.0.0.1:3002
```

Zufallswerte kannst du zum Beispiel so erzeugen:

```bash
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

Erzeuge für `APP_SECRET` und `ENCRYPTION_KEY` jeweils einen eigenen Wert. Bewahre den `ENCRYPTION_KEY` dauerhaft und sicher auf: Ohne den ursprünglichen Schlüssel können gespeicherte API- und Dateiübertragungszugänge nicht mehr entschlüsselt werden.

Stripe, Amazon, Etsy und andere optionale Integrationen benötigen zusätzliche Variablen und eigene Zugangsdaten. Die Variablennamen findest du in der [Dienstkonfiguration](config/services.yaml).

#### 5. Abhängigkeiten installieren und Datenbank vorbereiten

```bash
composer install
npm ci
php bin/console doctrine:migrations:migrate --no-interaction
```

Lege den ersten Administrator in deiner eigenen Installation über die Konsole an.

```bash
php bin/console app:create-user you@example.com 'choose-a-strong-password' ROLE_ADMIN
```

> Achtung: Das Passwort kann bei diesem Befehl in deiner Shell-Historie landen. Verwende ihn nur in einer geschützten lokalen Umgebung und ändere das Passwort anschließend.

Für eine ausschließlich lokale Testdatenbank können optional Fixtures geladen werden:

```bash
php bin/console doctrine:fixtures:load
```

> Achtung: Der Fixture-Befehl leert standardmäßig die betroffenen Tabellen. Niemals gegen eine Datenbank mit wichtigen Daten ausführen.

#### 6. Assets und Text-zu-SVG-Dienst starten

Einmaliger CSS-Build:

```bash
php bin/console tailwind:build
```

Der lokale Node-Dienst wandelt Texte in SVG-Pfade um:

```bash
node scripts/text-to-svg-server.js
```

Der Healthcheck sollte anschließend antworten:

```bash
curl http://127.0.0.1:3000/health
```

Während der Frontend-Entwicklung kann Tailwind im Watch-Modus laufen:

```bash
php bin/console tailwind:build --watch
```

#### 7. Queue-Worker und Webanwendung starten

Starte den Messenger-Worker in einem eigenen Terminal:

```bash
php bin/console messenger:consume async -vv
```

Starte danach die Anwendung:

```bash
symfony serve
```

Öffne auf der von Symfony angezeigten lokalen Adresse den Pfad `/resend-verification`. Gib dort die E-Mail-Adresse des gerade angelegten Administrators ein. Lass den Worker laufen, öffne den Mailpit-Posteingang unter `http://127.0.0.1:8025` und folge dem Bestätigungslink. Er gilt 24 Stunden. Melde dich anschließend unter `/login` mit der bestätigten Adresse und deinem Passwort an.

#### 8. Installation prüfen

```bash
php bin/console about
php bin/console doctrine:schema:validate
php bin/phpunit
node --check scripts/text-to-svg-server.js
```

Die interaktive API-Dokumentation findest du auf deiner laufenden Instanz unter `/api/doc`. Die [Messenger-Konfiguration](config/packages/messenger.yaml) zeigt, welche Nachrichten der Worker verarbeitet.

### Häufige Fragen

#### Ist SHOP2LASER kostenlos?

Der Quellcode ist als Open-Source-Projekt verfügbar. Für Hosting, Domain, E-Mail-Versand, externe APIs und weitere Infrastruktur können trotzdem Kosten entstehen. Die Unterstützung durch Erik Herbert oder Nico Fischer wird nach Stundensatz abgerechnet.

#### Welche Lizenz gilt?

Maßgeblich ist die Lizenzdatei der jeweiligen Repository-Version. Falls deiner Kopie keine `LICENSE`-Datei beiliegt, kläre die Nutzungs-, Änderungs- und Weitergaberechte vor einem produktiven oder kommerziellen Einsatz. Eine öffentliche Quellcode-Ablage allein ersetzt keine eindeutige Lizenz.

#### Steuert SHOP2LASER meinen Laser direkt?

Im Normalfall erzeugt SHOP2LASER Produktionsdateien, die du in deiner Lasersoftware öffnest. Für unterstützte Epilog-Konfigurationen können zusätzlich PRN-Dateien erzeugt werden. Die Bedienung und Sicherheitsprüfung der Maschine bleibt immer Aufgabe des Betreibers.

#### Funktioniert SHOP2LASER nur mit einem bestimmten Hersteller?

Nein. SVG ist herstellerübergreifend nutzbar, sofern die eingesetzte Lasersoftware das Format korrekt verarbeitet. Maschinen- und softwareabhängige Besonderheiten müssen getestet werden. Die direkte PRN-Ausgabe ist derzeit speziell für konfigurierte Epilog-Modelle vorgesehen.

#### Welche Shops und Systeme kann ich anbinden?

Im Projekt sind Integrationen für Amazon, Etsy, Shopify, Vario und JTL-Wawi sowie eine allgemeine JSON-Import-API vorhanden. Zusätzlich können ZIP-Dateien über FTPS oder WebDAV verarbeitet werden. Jede Anbindung benötigt eigene Zugangsdaten und kann zusätzliche Konfiguration beim Plattformanbieter erfordern.

#### Kann ich Bestellungen auch ohne Shop-Anbindung bearbeiten?

Ja. Bestellungen und Positionen können in der Anwendung angelegt beziehungsweise über die JSON-API importiert werden. So lässt sich SHOP2LASER auch mit individuellen Connectoren oder internen Systemen verwenden.

#### Was ist der Unterschied zwischen Produkt, Raster, Vorrichtung und Produktionsauftrag?

- Ein **Produkt** beschreibt Größe, Seiten und personalisierbare Elemente.
- Ein **Raster** legt fest, wie Produkte auf einer Arbeitsfläche angeordnet werden.
- Eine **Vorrichtung (Jig)** ist eine aus dem Raster erzeugte Positionierhilfe.
- Ein **Produktionsauftrag (Task)** verbindet konkrete Bestellpositionen mit einem Raster und erzeugt die Produktionsdateien.

#### Welche Dateien erzeugt SHOP2LASER?

Die Anwendung erzeugt vor allem SVG-Dateien für einzelne oder mehrere Produktseiten sowie PDF-Laufzettel. Mehrere Dateien können als ZIP bereitgestellt werden. Mit einem separaten Epilog-Runner können für unterstützte Geräte außerdem PRN-Dateien erzeugt werden.

#### Brauche ich den Text-zu-SVG-Dienst?

Für eine zuverlässige Umwandlung personalisierter Texte in Pfade sollte der mitgelieferte Node-Dienst laufen. Ohne ihn können abhängig vom Workflow Fallbacks greifen, die Ausgabe sollte dann jedoch besonders sorgfältig geprüft werden.

#### Ist die Anwendung nach dem lokalen Start produktionsbereit?

Nein. Ein Produktivbetrieb benötigt mindestens einen abgesicherten Webserver, TLS, sichere Secrets, Backups, Monitoring, Worker-Prozessverwaltung, geplante Import- und Wartungsjobs sowie Tests mit den tatsächlichen Shop-, Produkt- und Laserdaten.

#### Wo bekomme ich Hilfe?

Für Einrichtung und Beratung auf Stundensatzbasis kannst du [Erik Herbert](mailto:info@erikherbert.de) oder [Nico Fischer](mailto:info@fischernico.de) kontaktieren. Gib am besten kurz an, welche Shops oder ERP-Systeme, welche Laser und welches gewünschte Produktionsziel du verwendest.

---

## English (US)

### What is SHOP2LASER?

SHOP2LASER connects orders, product templates, and laser production in one continuous workflow. The web application receives personalized order data from online stores, ERP systems, or its own API, maps that data to the correct products, and generates production-ready files.

A typical workflow looks like this:

```text
Store / ERP / API → Order → Product template → Grid → Production job → SVG / PDF / PRN
```

SHOP2LASER is designed for workshops, retailers, manufacturers, and makers that engrave or cut personalized products. It standardizes recurring steps, reduces personalization errors, and efficiently combines multiple orders for production.

The project is now open source. You can self-host, inspect, customize, and develop the source code within the terms of the license that applies to this repository.

> SHOP2LASER does not replace safe laser operation or final verification in the software used with your machine. Power, speed, focus, material suitability, and all other machine parameters must be reviewed by qualified operators.

### What can I do with SHOP2LASER?

| Area | Capabilities |
| --- | --- |
| Products | Create reusable product templates with dimensions, sides, notes, and mappings to external item numbers |
| Personalization | Manage text, images, combined text-and-image elements, slots, and previously personalized SVG content |
| Media | Centrally manage custom fonts, images, and production colors |
| Sales channels | Import products and orders from systems including Amazon, Etsy, Shopify, and Vario |
| ERP and file imports | Connect JTL-Wawi and process ZIP/file imports through FTPS or WebDAV |
| Custom integrations | Validate and import orders through a token-protected JSON API |
| Lasers | Manage multiple laser machines with manufacturer, model, work area, and export destination |
| Grids | Create reusable production layouts with rows, columns, spacing, margins, and product orientation |
| Jigs | Preview positioning jigs and export them as SVG or, with a configured Epilog integration, PRN |
| Production jobs | Group order items, automatically split them across multiple jobs, and track production status |
| Output | Generate single- or multi-sided laser SVGs, ZIP archives, and PDF job sheets |
| Automation | Automate product and order imports, job creation, and file transfers through workers and scheduled jobs |
| Security | Use roles, API tokens, encrypted credentials, two-factor authentication, and WebAuthn/passkeys |

Standard SVG output can be processed in LightBurn or another SVG-compatible laser application. The project also includes a PRN integration for Epilog machines, which requires a separately configured Epilog runner.

### Laser compatibility and EPILOG integration

SHOP2LASER is particularly well suited for production environments using **Ruida controllers**, **EPILOG lasers**, and selected **xTool machines**:

- **Ruida:** SVG-based workflows, typically through LightBurn or RDWorks. The work area, origin, and export path can be configured in SHOP2LASER.
- **EPILOG:** In addition to SVG output, direct PRN generation is available through a separately operated EPILOG runner. Different generators are used for current Processes-based machines and for Fusion, G2, and legacy models.
- **xTool:** D1, D1 Pro, P2, M1, and S1 are included as machine profiles. Support is partially based on SVG or batch workflows and must be verified with the xTool software and firmware used in production.

The SHOP2LASER team serves as an **integration partner for clearly defined, self-contained EPILOG projects**. These projects may include workflow analysis, SHOP2LASER and EPILOG runner setup, model-specific configuration, and testing and acceptance with the actual machine. Scope and pricing are agreed upon separately for each project; this does not constitute blanket approval or a functional guarantee for every machine or firmware variant in a model family.

#### Lasers and controllers currently included in the system

The following list reflects the profiles currently selectable in SHOP2LASER. A listed profile means that the manufacturer, model, and work area are defined in the system. It does not automatically mean that every hardware and firmware variant has a fully tested direct integration.

- **Ruida:** Standard profile for Ruida controllers
- **EPILOG – full Print API profile:** Fusion Pro 24, Fusion Pro 32, Fusion Pro 36, Fusion Pro 48, Fusion Edge 12, Fusion Edge 24, Fusion Edge 36, Fusion Maker 12, Fusion Maker 24, Fusion Maker 36, G100 4x4, and G100 6x6
- **EPILOG – partial or model-specific support:** G2, Fusion 32 M2, Fusion 40 M2, Fusion 32, Fusion 32 FiberMark, Fusion 40, FiberMark 24, FiberMark 24 S2, Zing 16, Zing 24, Helix 24, Mini 18, Mini 24, and EXT 36
- **xTool:** D1, D1 Pro, P2, M1, and S1
- **OMTech:** K40 Plus, Polar Laser, Polar Plus, Turbo-535, Turbo-646, Turbo-756, Turbo-747, Turbo-758, Turbo-968, Max-750, Max-1060R, Max-1060, Max-1393, Max-1493, Max-1615, Pronto-40, Pronto-45, Pronto-60, Pronto-75, F-20, F-30, F-50, M-30, M-60, and FC-Series
- **Glowforge:** Basic, Pro, and Aura
- **Trotec:** Speedy 100, Speedy 300, and Speedy 400
- **Universal Laser:** VLS2.30, VLS3.30, and VLS4.60
- **Boss Laser:** LS-1416, LS-1630, and LS-2436
- **Thunder Laser:** Nova 24, Nova 35, and Nova 51
- **Additional controller and machine profiles:** CanCam, Cubiio 2, FabKit, Gerbil-STM, GRBL, GRBL-LPC, GRBL-M3, iLaser, JCZFiber, LinuxCNC, Marlin, Smoothieware, SnapMaker, TopWisdom, and Trocen-AWC

For Ruida and other SVG-based systems, file compatibility is usually the key consideration. The EPILOG integration additionally covers machine-specific process data and PRN output. With xTool, the available level of automation depends more heavily on the model, software version, and required batch workflow.

### Videos and tutorials

Visit the official YouTube channel for practical videos about SHOP2LASER, products, sales channels, and production workflows:

**[Watch SHOP2LASER on YouTube](https://www.youtube.com/@SHOP2LASER)**

### Who can help me set it up?

The former owners of SHOP2LASER continue to provide setup and consulting services:

- **Erik Herbert:** [info@erikherbert.de](mailto:info@erikherbert.de)
- **Nico Fischer:** [info@fischernico.de](mailto:info@fischernico.de)

They can help with topics such as:

- Installation and secure production hosting
- Migration of existing product and order data
- Connections to Amazon, Etsy, Shopify, Vario, JTL-Wawi, or custom systems
- Configuration of products, personalization fields, grids, and lasers
- Epilog integration, file transfer, and production automation
- Training, troubleshooting, and custom development

Setup and consulting are paid services billed at an hourly rate. Scope, availability, and rates are agreed upon directly with Erik Herbert or Nico Fischer. The open-source release does not include free setup, individual support, or hosted service.

### How can I set up SHOP2LASER myself?

The following steps describe a local development installation. A production deployment also requires TLS, backups, monitoring, continuously running workers, scheduled jobs, and appropriate secret management.

> **December 9, 2026:** On a fresh clone, Composer 2.11 blocks installation because security advisories affect the Symfony 7.2 packages required by [composer.json](composer.json). Continue with dependency installation and the steps that follow once a corrected version is available.

#### 1. Requirements

- PHP 8.2 or newer; PHP 8.4 is recommended
- PHP extensions: `ctype`, `dom`, `gd`, `iconv`, `pdo_mysql`, `xsl`, and `zip`
- Composer
- MariaDB 11.4
- Node.js and npm
- Docker with Docker Compose for the included local database, or your own MariaDB server
- Symfony CLI for a convenient local web server

The Node.js `canvas` package requires native libraries. On macOS, install them with Homebrew:

```bash
brew install pkg-config cairo pango libpng jpeg giflib librsvg pixman
```

#### 2. Clone the public repository

Clone the repository, then enter the project directory:

```bash
git clone https://github.com/shop2laserprojects/shop2laser_symfony.git
cd shop2laser_symfony
touch .env
```

#### 3. Start the database

The included Compose configuration starts MariaDB 11.4:

```bash
docker compose up -d db
docker compose ps
```

Start Mailpit to receive the first administrator’s verification email. These port bindings keep SMTP and the inbox on your local machine.

```bash
docker compose run -d --rm -p 127.0.0.1:1025:1025 -p 127.0.0.1:8025:8025 mailer
```

#### 4. Create your local configuration

Symfony first reads the `.env` file created in step 2. Store your local settings and credentials in `.env.local`, which Git ignores.

A minimal example for the included MariaDB service:

```dotenv
APP_ENV=dev
APP_SECRET=replace-with-a-long-random-value
ENCRYPTION_KEY=replace-with-another-long-random-value

DATABASE_HOST=127.0.0.1
DATABASE_PORT=3306
DATABASE_NAME=shop2laser
DATABASE_USER=root
DATABASE_PASSWORD=root

MESSENGER_TRANSPORT_DSN=doctrine://default?auto_setup=0
MAILER_DSN=smtp://127.0.0.1:1025
LOCK_DSN=flock
HTTPS_ONLY=0
CORS_ALLOW_ORIGIN='^https?://(localhost|127\.0\.0\.1)(:[0-9]+)?$'

TEXT_TO_SVG_SERVER_URL=http://127.0.0.1:3000
EPILOG_SERVER_URL=http://127.0.0.1:3002
```

You can generate random values with the following command:

```bash
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

Generate separate values for `APP_SECRET` and `ENCRYPTION_KEY`. Keep the `ENCRYPTION_KEY` safe and permanent: stored API and file-transfer credentials cannot be decrypted without the original key.

Stripe, Amazon, Etsy, and other optional integrations require additional environment variables and service-specific credentials. See the [service configuration](config/services.yaml) for the variable names.

#### 5. Install dependencies and prepare the database

```bash
composer install
npm ci
php bin/console doctrine:migrations:migrate --no-interaction
```

Create the first administrator from the console on your own installation.

```bash
php bin/console app:create-user you@example.com 'choose-a-strong-password' ROLE_ADMIN
```

> Warning: This command may store the password in your shell history. Use it only in a protected local environment and change the password afterward.

You can optionally load fixtures into a local test database:

```bash
php bin/console doctrine:fixtures:load
```

> Warning: The fixture command clears the affected tables by default. Never run it against a database containing important data.

#### 6. Build assets and start the text-to-SVG service

Build the CSS once:

```bash
php bin/console tailwind:build
```

The local Node.js service converts text to SVG paths:

```bash
node scripts/text-to-svg-server.js
```

Its health endpoint should now respond:

```bash
curl http://127.0.0.1:3000/health
```

During frontend development, Tailwind can run in watch mode:

```bash
php bin/console tailwind:build --watch
```

#### 7. Start the queue worker and web application

Run the Messenger worker in a separate terminal:

```bash
php bin/console messenger:consume async -vv
```

Then start the application:

```bash
symfony serve
```

Open `/resend-verification` at the local address printed by Symfony. Enter the email address you used to create the administrator. Keep the worker running, open the Mailpit inbox at `http://127.0.0.1:8025`, and follow the verification link. It expires after 24 hours. Then sign in at `/login` with the verified address and your password.

#### 8. Verify the installation

```bash
php bin/console about
php bin/console doctrine:schema:validate
php bin/phpunit
node --check scripts/text-to-svg-server.js
```

Open `/api/doc` on your running instance for the interactive API documentation. The [Messenger configuration](config/packages/messenger.yaml) shows which messages the worker processes.

### Frequently asked questions

#### Is SHOP2LASER free?

The source code is available as an open-source project. Hosting, domains, email delivery, third-party APIs, and other infrastructure may still cost money. Support from Erik Herbert or Nico Fischer is billed at an hourly rate.

#### Which license applies?

The license file included with the specific repository version is authoritative. If your copy does not contain a `LICENSE` file, clarify the rights to use, modify, and redistribute the software before production or commercial use. A public source repository alone does not establish an unambiguous license.

#### Does SHOP2LASER control my laser directly?

SHOP2LASER normally generates production files that you open in your laser software. It can also create PRN files for supported Epilog configurations. Machine operation and safety verification always remain the operator's responsibility.

#### Does SHOP2LASER only work with one manufacturer?

No. SVG output is manufacturer-independent as long as your laser software handles the format correctly. Machine- and software-specific behavior must be tested. Direct PRN output is currently designed specifically for configured Epilog models.

#### Which stores and systems can I connect?

The project includes integrations for Amazon, Etsy, Shopify, Vario, and JTL-Wawi, plus a general JSON import API. It can also process ZIP files through FTPS or WebDAV. Each integration requires its own credentials and may require additional setup with the third-party platform.

#### Can I process orders without connecting a store?

Yes. You can create orders and order items in the application or import them through the JSON API. This allows SHOP2LASER to work with custom connectors and internal systems.

#### What is the difference between a product, grid, jig, and production job?

- A **product** defines its size, sides, and customizable elements.
- A **grid** defines how products are arranged on a work area.
- A **jig** is a positioning aid generated from a grid.
- A **production job (task)** combines actual order items with a grid and produces the output files.

#### Which files does SHOP2LASER generate?

The application primarily generates SVG files for one or more product sides and PDF job sheets. Multiple files can be packaged as ZIP archives. A separate Epilog runner can also generate PRN files for supported machines.

#### Do I need the text-to-SVG service?

The included Node.js service should be running to reliably convert personalized text to paths. Depending on the workflow, fallbacks may be used without it, but the resulting output requires especially careful review.

#### Is the application production-ready after I start it locally?

No. Production use requires at least a secured web server, TLS, safe secret storage, backups, monitoring, worker process management, scheduled import and maintenance jobs, and testing with your actual stores, products, and laser equipment.

#### Where can I get help?

For setup and consulting billed at an hourly rate, contact [Erik Herbert](mailto:info@erikherbert.de) or [Nico Fischer](mailto:info@fischernico.de). Include the stores or ERP systems you use, your laser models, and your intended production workflow so they can assess your needs.
