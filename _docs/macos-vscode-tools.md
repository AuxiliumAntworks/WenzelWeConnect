# macOS- und VS-Code-Tools fuer Wenzel WeConnect

Stand: 2026-06-30

Diese Liste beschreibt die Programme, Extensions und Hilfstools, die fuer die
lokale Arbeit an diesem Projekt unter aktuellem macOS sinnvoll oder notwendig
sind. Sie ist auf dieses Repository zugeschnitten.

## Kurzfassung

Pflicht:

- macOS mit Terminal
- Xcode Command Line Tools
- Homebrew
- Git
- Visual Studio Code
- PHP CLI mit Projektanforderung `>=8.3`
- Composer
- MySQL-Client oder MariaDB/MySQL-GUI

Empfohlen:

- PHP Intelephense fuer VS Code
- PHP Debug mit Xdebug
- DotENV Extension
- SQLTools plus MySQL/MariaDB Driver
- SFTP Extension nur, wenn Deploy direkt aus VS Code erfolgen soll
- Markdown-Extension fuer `_docs`

Optional:

- Node.js fuer kleine lokale Hilfsskripte
- Sequel Ace, TablePlus oder DBeaver fuer DB-Analyse
- GitLens
- PHP CS Fixer oder PHPCS

## Projektanforderungen

Aus `composer.json`:

```json
{
  "require": {
    "php": ">=8.3",
    "ext-pdo": "*",
    "ext-json": "*",
    "ext-mbstring": "*",
    "spomky-labs/otphp": "^11.3",
    "endroid/qr-code": "^5.0",
    "mpdf/mpdf": "^8.2.5"
  }
}
```

Praktisch bedeutet das:

- PHP muss mindestens Version 8.3 haben.
- `pdo`, `json` und `mbstring` muessen aktiv sein.
- Fuer PDF-Funktionen mit mPDF ist `gd` sehr empfehlenswert und je nach
  Serverkonfiguration erforderlich.
- Fuer Datenbankarbeit wird MySQL/MariaDB-Zugriff benoetigt.
- Fuer `.env`-basierte Remote-DB-Strukturabfragen wird PHP CLI mit PDO MySQL
  benoetigt.

## Basisinstallation macOS

### 1. Xcode Command Line Tools

Notwendig fuer Git, Compiler-Hilfen und einige Homebrew-Pakete.

```bash
xcode-select --install
```

Pruefen:

```bash
xcode-select -p
```

### 2. Homebrew

Homebrew ist der Paketmanager fuer macOS. Er installiert CLI-Tools und Apps
sauber in `/opt/homebrew` auf Apple Silicon oder `/usr/local` auf Intel Macs.

Installieren:

```bash
/bin/bash -c "$(curl -fsSL https://raw.githubusercontent.com/Homebrew/install/HEAD/install.sh)"
```

Pruefen:

```bash
brew --version
brew doctor
```

### 3. Git

```bash
brew install git
```

Pruefen:

```bash
git --version
```

Empfohlene Basis-Konfiguration:

```bash
git config --global user.name "Dein Name"
git config --global user.email "deine.mail@example.com"
git config --global init.defaultBranch main
```

### 4. Visual Studio Code

Installation per Homebrew:

```bash
brew install --cask visual-studio-code
```

Danach VS Code starten und sicherstellen, dass das `code` CLI verfuegbar ist:

```bash
code --version
```

Falls `code` nicht verfuegbar ist:

1. VS Code oeffnen.
2. `Cmd + Shift + P`
3. `Shell Command: Install 'code' command in PATH`

## PHP fuer dieses Projekt

### Empfehlung

Fuer dieses Projekt reicht PHP `>=8.3`. Lokal ist eine aktuelle Homebrew-PHP
Version sinnvoll. Wenn die Produktionsumgebung exakt PHP 8.3 nutzt, ist
`php@8.3` fuer maximale Naehe zur Produktion sinnvoll. Wenn keine harte
Produktionsbindung besteht, kann das aktuelle `php`-Paket verwendet werden.

Installation aktuelles PHP:

```bash
brew install php
```

Alternative fuer PHP 8.3:

```bash
brew install php@8.3
```

Pruefen:

```bash
php -v
which php
php -m
```

Wichtige Extensions pruefen:

```bash
php -m | grep -E 'PDO|pdo_mysql|json|mbstring|gd'
```

### VS-Code-Pfad fuer PHP

Pfad ermitteln:

```bash
which php
```

VS Code `settings.json`:

```json
{
  "php.validate.executablePath": "/opt/homebrew/bin/php"
}
```

Auf Intel Macs kann der Pfad auch sein:

```json
{
  "php.validate.executablePath": "/usr/local/bin/php"
}
```

## Composer

Composer verwaltet die PHP-Abhaengigkeiten in `vendor/`.

Installation per Homebrew:

```bash
brew install composer
```

Pruefen:

```bash
composer --version
```

Projektabhaengigkeiten installieren:

```bash
composer install
```

Autoload aktualisieren:

```bash
composer dump-autoload
```

## Datenbanktools

### MySQL Client

Fuer direkte CLI-Abfragen gegen lokale oder Remote-Datenbanken:

```bash
brew install mysql-client
```

Da `mysql-client` bei Homebrew keg-only sein kann, muss ggf. der PATH ergaenzt
werden:

```bash
echo 'export PATH="$(brew --prefix mysql-client)/bin:$PATH"' >> ~/.zshrc
source ~/.zshrc
```

Pruefen:

```bash
mysql --version
```

### Remote-DB-Struktur fuer dieses Projekt

Dieses Repository enthaelt:

```bash
tools/remote-db-structure.php
```

Verbindung pruefen:

```bash
php tools/remote-db-structure.php --check
```

Dokumentation erzeugen:

```bash
php tools/remote-db-structure.php --write-doc
```

Ergebnis:

```text
_docs/datenbankstruktur.md
```

### DB-GUI optional

Eine GUI ist nicht zwingend notwendig, aber fuer Schemaanalyse hilfreich.

Empfohlene Optionen:

- Sequel Ace
- TablePlus
- DBeaver Community

Wichtig: Zugangsdaten nie in Screenshots, Dokumentation oder Commits
uebernehmen.

## Node.js optional

Das Projekt ist primaer PHP-basiert. Node.js ist nicht fuer die Laufzeit
erforderlich, aber nuetzlich fuer lokale Hilfsskripte, Auswertungen oder
Formatierung.

Installation:

```bash
brew install node
```

Pruefen:

```bash
node -v
npm -v
```

## VS-Code Extensions

### Pflichtnah empfohlen

| Extension | Marketplace-ID | Zweck |
| --- | --- | --- |
| PHP Intelephense | `bmewburn.vscode-intelephense-client` | PHP-Autocomplete, Navigation, Symbolsuche |
| PHP Debug | `xdebug.php-debug` | Debugging mit Xdebug |
| DotENV | `mikestead.dotenv` | Syntaxhilfe fuer `.env` |
| SQLTools | `mtxr.sqltools` | DB-Verbindungen in VS Code |
| SQLTools MySQL/MariaDB | `mtxr.sqltools-driver-mysql` | MySQL/MariaDB-Treiber fuer SQLTools |
| Markdown All in One | `yzhang.markdown-all-in-one` | Pflege von `_docs` |

Installation per VS-Code-CLI:

```bash
code --install-extension bmewburn.vscode-intelephense-client
code --install-extension xdebug.php-debug
code --install-extension mikestead.dotenv
code --install-extension mtxr.sqltools
code --install-extension mtxr.sqltools-driver-mysql
code --install-extension yzhang.markdown-all-in-one
```

### Optional empfohlen

| Extension | Marketplace-ID | Zweck |
| --- | --- | --- |
| GitLens | `eamodio.gitlens` | Git-Historie, Blame, Vergleich |
| PHP CS Fixer | `junstyle.php-cs-fixer` | PHP-Formatierung, falls PHP CS Fixer genutzt wird |
| phpcs | `shevaua.phpcs` | PHPCS-Integration, falls PHPCS genutzt wird |
| EditorConfig | `editorconfig.editorconfig` | Einheitliche Editor-Regeln, falls `.editorconfig` ergaenzt wird |
| SFTP | projektabhaengig | Upload aus VS Code, passend zu `.vscode/sftp.json` |

Hinweis zu SFTP/FTP:

- Im Repository existiert `.vscode/sftp.json`.
- Aktuell ist dort FTP konfiguriert.
- Zugangsdaten und Serverdaten sollten langfristig nicht versioniert werden.
- Besser: lokale VS-Code-User-Settings oder ein nicht versioniertes
  `.vscode/sftp.local.json`-Konzept.

## Empfohlene VS-Code Settings

Beispiel fuer User- oder Workspace-Settings:

```json
{
  "php.validate.enable": true,
  "php.validate.executablePath": "/opt/homebrew/bin/php",
  "files.associations": {
    "*.mdf": "markdown"
  },
  "files.exclude": {
    "**/.DS_Store": true
  },
  "search.exclude": {
    "vendor": true,
    "_docs/changelogs.md": true
  }
}
```

Warum `search.exclude`?

`_docs/changelogs.md` ist sehr gross und kann normale Suchergebnisse
dominieren. Fuer fachliche Code-Suche sind `app/`, `public/`, `tools/` und
`_database/` meist relevanter.

## Projektpruefungen

Nach Installation:

```bash
php -v
php -m | grep -E 'PDO|pdo_mysql|json|mbstring|gd'
composer install
php tools/remote-db-structure.php --check
```

Optional:

```bash
php tools/design-system-audit.php
```

## Empfohlene Brew-Installation in einem Block

```bash
brew install git php composer mysql-client node
brew install --cask visual-studio-code
```

Falls Produktionsnaehe zu PHP 8.3 wichtiger ist als die jeweils aktuelle
Homebrew-PHP-Version:

```bash
brew install php@8.3 composer mysql-client node
```

## Pflegehinweise

- Diese Datei nach groesseren Toolwechseln aktualisieren.
- PHP-Version mit Produktionsserver abgleichen.
- VS-Code-Extensions nicht blind erzwingen; fuer das Team lieber als
  Empfehlung dokumentieren.
- Zugangsdaten duerfen nicht in Dokumentation, Screenshots oder Commits.
- `.env`, `.vscode/sftp.json` und Deployment-Konfigurationen regelmaessig auf
  versehentlich versionierte Secrets pruefen.

## Quellen

- Homebrew: https://brew.sh/
- Homebrew PHP Formula: https://formulae.brew.sh/formula/php
- Homebrew MySQL Client Formula: https://formulae.brew.sh/formula/mysql-client
- Homebrew Git Formula: https://formulae.brew.sh/formula/git
- Homebrew Visual Studio Code Cask: https://formulae.brew.sh/cask/visual-studio-code
- Composer Download: https://getcomposer.org/download/
- VS Code macOS Setup: https://code.visualstudio.com/docs/setup/mac
- PHP Supported Versions: https://www.php.net/supported-versions.php
