# Minimal Setup & Run Guide

```shell
brew install pkg-config cairo pango libpng jpeg giflib librsvg pixman
```

1. **Install Symfony CLI**
   ```bash
   brew install symfony-cli/tap/symfony-cli
   ```

2. **Install PHP (8.4 or required version)**
   ```bash
   brew install php@8.4
   ```

3. **Install Composer**
   ```bash
   brew install composer
   ```

4. **Install NSS (for Firefox SSL certs on macOS)**
   ```bash
   brew install nss
   ```
   *(Restart Firefox afterwards if needed.)*

5. **Install local SSL certificate (optional)**
   ```bash
   symfony server:ca:install
   ```

6. **Install project dependencies**
   ```bash
   composer install
   ```

7. **Start Docker services**
   ```bash
   docker-compose up -d
   ```

8. **Run database migrations**
   ```bash
   php bin/console doctrine:migrations:migrate
   ```

9. **Run database fixtures**
   ```bash
   bin/console doctrine:fixtures:load
   ```

10. **Start Symfony server (background)**
   ```bash
   symfony serve -d
   ```
   Your app should be at `https://127.0.0.1:8000`.

11. **Get Login Info**
   ```
   In PhpStorm open the Database tab and look for the `user` table
   Grab a e-mail address Password is `password`
   ```

12. **Optional: Tailwind watcher**
    ```bash
    bin/console tailwind:build --watch
    ```

13. **Optional: Mailpit**
    http://127.0.0.1:64566/ (maybe check with docker ps)
    also check port for .env
    dont forget to execute messenger
    ```
    bin/console messenger:consume
    ```

---

## Running Cypress Tests

1. **Install Node.js** (if not already installed):
   ```bash
   brew install node
   ```

2. **Install Cypress** (in your project directory):
   ```bash
   npm install --save-dev cypress
   ```
   or
   ```bash
   yarn add --dev cypress
   ```

3. **Run Cypress interactively**:
   ```bash
   npx cypress open
   ```
   This launches the Cypress Test Runner.

4. **Run Cypress headless**:
   ```bash
   npx cypress run
   ```
   Runs all tests in a headless Electron browser by default.

```

---

## Lizenz

Dieses Projekt steht unter der [MIT-Lizenz](LICENSE).

Hinweis: Die Schriftart „Mont" (Fontfabric) ist kommerziell lizenziert und
daher nicht im Repository enthalten (siehe `assets/styles/epilog.css`).
Die Schriftarten Chewy, Slackey und Go Noto Kurrent stehen unter OFL/Apache-Lizenz;
Clash Grotesk unterliegt der ITF Free Font License.

## Markenhinweise

Die MIT-Lizenz gewährt keine Rechte an Namen, Logos oder Marken. „SHOP2LASER"
ist eine Marke der jeweiligen Rechteinhaber. „Epilog", „OMTech" und weitere
genannte Hersteller- und Gerätebezeichnungen sind Marken der jeweiligen
Unternehmen; dieses Projekt steht in keiner Verbindung zu diesen und wird von
ihnen weder unterstützt noch freigegeben.
