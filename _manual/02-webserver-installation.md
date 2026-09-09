# Webserver, Installation und Konfiguration

## Produktionsanforderungen

### Pflichtkomponenten

- Linux-Webserver oder Hosting/Plesk mit Apache oder Nginx und PHP-FPM
- PHP **größer als 8.4**, praktisch PHP 8.5 oder neuer
- MariaDB/MySQL mit InnoDB und `utf8mb4`
- Composer 2 für reproduzierbare Abhängigkeiten
- TLS-Zertifikat und ausschließlich HTTPS im Produktivbetrieb

Pflicht-PHP-Erweiterungen laut Anwendung und Composer:

- `pdo`, `pdo_mysql`
- `json`
- `dom`
- `mbstring`

Für den vollständigen Funktionsumfang erforderlich beziehungsweise dringend empfohlen:

- `curl` – Microsoft Graph/OAuth und externe HTTP-Dienste
- `openssl` – Token-, TOTP-, PDF-Passwort- und Secret-Verschlüsselung
- `fileinfo` – sichere Upload-Typerkennung
- `gd` – Bilder, QR-/PDF-Verarbeitung
- `zip` – Office-/Archivdateien
- `intl` – internationale Formatierung
- OPcache – Produktionsleistung

Bei Ausschreibungs-Uploads bedeutet `Class "App\Services\finfo" not found` einen fehlenden Klassenimport im Dokumentenservice. Die Korrektur vom 09.09.2026 in `app/Services/TenderDocumentService.php` muss auf dem Webserver eingespielt sein; sie betrifft Dokumente und Chatanhänge. Eine Datenbankmigration ist nicht erforderlich. Die Erweiterung `fileinfo` muss weiterhin im tatsächlich verwendeten PHP-FPM aktiviert sein.

Optional:

- `pdo_sqlsrv` oder `sqlsrv` und Microsoft ODBC Driver für direkten MSSQL-Zugriff. Alternativ funktioniert der HTTP-Connector mit `curl`.

Composer installiert insbesondere mPDF/FPDI, QR-Code, OTP und deren Abhängigkeiten. Node.js ist für den Webbetrieb nicht erforderlich; es wird nur für Playwright-/Entwicklungstests verwendet.

### Empfohlene PHP-Grenzen

Die Werte müssen zum tatsächlichen Datenvolumen passen:

```ini
memory_limit = 256M
upload_max_filesize = 32M
post_max_size = 40M
max_execution_time = 120
max_input_vars = 5000
```

PDF-Erzeugung und große Importe können mehr Laufzeit benötigen. Cronjobs laufen über CLI-PHP und dürfen nicht an niedrigen Web-Timeouts hängen.

## Zusätzliche Host-Werkzeuge

Für Deployment und Betrieb:

- `git` oder ein kontrollierter anderer Deploymentweg
- `bash`
- `mariadb-dump` oder `mysqldump`
- `zip` und `unzip`
- `sha256sum` oder `shasum`
- `rclone` für OneDrive-Backups
- `cron` beziehungsweise Plesk „Geplante Aufgaben“

## Webroot und Rewrite

Der Domain-Document-Root soll auf `<projekt>/public` zeigen. `public/.htaccess` leitet alle nicht real vorhandenen Pfade an `public/index.php` weiter und setzt Sicherheitsheader. Apache benötigt mindestens `mod_rewrite`; `mod_headers` ist für die Headerregeln empfohlen. `AllowOverride` muss die `.htaccess`-Regeln zulassen.

Der Projektroot besitzt einen Fallback für Fehlkonfigurationen, ist aber nicht der bevorzugte Webroot. Bei Nginx muss die gleiche Logik eingerichtet werden:

```nginx
root /pfad/zu/weconnect/public;
index index.php;

location / {
    try_files $uri $uri/ /index.php?$query_string;
}

location ~ \.php$ {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_pass unix:/run/php/php-fpm.sock;
}

location ~ /\. {
    deny all;
}
```

Socket/PHP-Pool sind hostabhängig. `_database`, `_docs`, `_readme`, `app`, `import`, `storage`, `tools`, `vendor`, `.env` und `.git` dürfen nie direkt über HTTP ausgeliefert werden.

## Installation

1. Repository in ein nicht öffentlich beschreibbares Projektverzeichnis deployen.
2. `.env` aus `_manual/env.example` als Vorlage erstellen, Modus 600 setzen und echte Werte außerhalb von Git verwalten.
3. Produktionsabhängigkeiten installieren:

   ```bash
   composer install --no-dev --prefer-dist --optimize-autoloader
   ```

4. `storage/`, `tmp/` und benötigte Importverzeichnisse für den PHP-FPM-/CLI-Benutzer beschreibbar machen. Quellcode und Konfigurationsdateien sollen nicht allgemein beschreibbar sein.
5. Datenbank und Benutzer mit ausschließlich den nötigen Rechten anlegen. Die Anwendung benötigt DML und für Migrationen DDL; wenn möglich separaten Migrationszugang verwenden.
6. Migrationen prüfen und ausführen, siehe `05-deployment-und-updates.md`.
7. Webroot auf `public/` setzen und HTTPS erzwingen.
8. `/admin/system/compatibility` als Sysadmin aufrufen.
9. Mailtransport, Microsoft-Verbindungen, Cronjobs und Backup einrichten.

## `.env`

Die Anwendung liest beim HTTP-Start ausschließlich `<projekt>/.env`. Der Parser unterstützt einfache `KEY=VALUE`-Zeilen und einfache/doppelte Anführungszeichen, aber keine komplexe Shell-Auswertung.

Unverzichtbar:

- `APP_ENV=production`
- `APP_DEBUG=0`
- `APP_URL=https://...`
- `APP_TIMEZONE=Europe/Vienna`
- starker, dauerhaft stabiler `APP_KEY`
- `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`

`APP_KEY` ist kryptografisches Schlüsselmaterial. Eine Änderung kann Microsoft-Tokens, verschlüsselte Secrets und Zugangscodes unbrauchbar machen. Vor Rotation müssen alle abhängigen Daten identifiziert, entschlüsselt/migriert und danach neu verschlüsselt oder neu verbunden werden.

## Dateirechte und wichtige Verzeichnisse

Mindestens beschreibbar für Web-PHP und teilweise CLI-PHP:

- `storage/` einschließlich Kunden-, Lead-, Ausschreibungs- und Angebotsdokumenten
- `storage/customer_document_templates/`
- `storage/offer-company-letterheads/`
- `storage/offer_pdf_archive/` und `storage/offer_mail_originals/`
- `tmp/`
- `import/import_sn/` mit `processing`, `archive`, `error`
- gegebenenfalls `import/import_adressen/`

Empfehlung: Verzeichnisse 750/770, Dateien 640/660, Besitzer/Gruppe passend zu Deployment- und PHP-Benutzer. Niemals pauschal 777 verwenden.

## Netzwerk und Firewall

Eingehend werden HTTPS sowie Microsoft-Webhook-Aufrufe benötigt. Ausgehend müssen DNS, HTTPS und gegebenenfalls SMTP/MSSQL erreichbar sein. Typische Ziele sind Microsoft Login/Graph, OneDrive über rclone, VIES, HMRC, OSRM, Nominatim, OpenStreetMap Tiles, Overpass, EZB und BMWET. Die vollständige aktuelle Liste steht in `_docs/externe-quellen.md`.

## Erste technische Prüfung

```bash
php -v
php -m
composer check
php tools/migrate.php status --check
php tools/check-mssql-drivers.php
```

Zusätzlich im Browser:

- `/admin/system/compatibility`
- `/admin/system`
- `/admin/settings/mail`
- `/admin/system/cron-jobs`
- `/admin/settings/backups`

Direkte Diagnose- oder Installationsskripte im Webroot sind ausdrücklich nicht vorgesehen.
