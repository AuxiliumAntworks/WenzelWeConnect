# Webserver, Installation und Konfiguration

## Produktionsanforderungen

### Pflichtkomponenten

- Linux-Webserver oder Hosting/Plesk mit Apache oder Nginx und PHP-FPM
- PHP **8.5.x**, technische Mindestversion **8.5.0**, obere Grenze **kleiner als 8.6.0** (`>=8.5.0 <8.6.0`)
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

### PHP-8.5-Kompatibilitätsprüfung

Die unterstützte Versionsreihe ist ausschließlich **PHP 8.5.x** in einer stabilen Ausgabe. PHP 8.4.x, 8.6.x und spätere Hauptversionen sowie Vorabversionen sind nicht freigegeben. `composer.json`, die Plattformanforderung in `composer.lock` und `App\Core\PhpRuntime` verwenden denselben Versionsbereich. `composer check:php` prüft dessen Übereinstimmung und Grenzfälle; dieser Test ist auch Teil von `composer check`.

**Tatsächlich geprüft: PHP 8.5.7 (CLI)** am 30.09.2026 mit den gezielten PHP-8.5-, KI-, Karten-/PDF- und Navigationsregressionen sowie der Versionsbereichsprüfung. Die technische Mindestversion 8.5.0 und andere Patchstände wurden nicht als eigene PHP-Laufzeit getestet. Für den Betrieb einen aktuellen stabilen Patchstand der Reihe 8.5 einsetzen und diesen vor der Bereitstellung in einer produktionsnahen Testumgebung prüfen; 8.5.7 ist ein Prüfnachweis, keine dauerhafte Patch-Empfehlung. CLI/Cron und PHP-FPM müssen beide die freigegebene Reihe und die erforderlichen Erweiterungen verwenden.

Eine neue PHP-Versionsreihe benötigt eine ausdrückliche Erweiterung des Bereichs nach Prüfung der Abhängigkeiten und Regressionen. Die derzeit gesperrten Reihen werden nicht allein durch ihr höheres Versionskennzeichen unterstützt. Der Online-Updatehinweis der Systemprüfung ist keine Freigabe für einen Versionswechsel.

Die Bereinigung vom 30.09.2026 ersetzt veraltete `curl_close()`- und `imagedestroy()`-Aufrufe durch die Freigabe der jeweiligen Objektreferenz. Gemeinsam bereitstellen: `app/Services/MailOfferAiService.php`, `ContactSignatureAiService.php`, `OfferLoadingImportAiService.php` und `IntermodalMapService.php` im selben Verzeichnis. Keine Migration, neuen Erweiterungen oder Konfigurationsänderungen erforderlich; API-Antworten, Fehlerbehandlung und Kartenbildausgabe bleiben erhalten.

Lokale Regressionen unter PHP 8.5 mit installierten Composer-Paketen sowie cURL und GD:

```sh
php -d error_reporting=32767 tests/php85_curl_compatibility_test.php
php -d error_reporting=32767 tests/php85_resource_runtime_test.php
php -d error_reporting=32767 tests/endroid_qr_code_php85_compatibility_test.php
php -d error_reporting=32767 tests/system_compatibility_check_test.php
php -d error_reporting=32767 tests/php_runtime_policy_test.php
```

Der bestehende cURL-Quelltest verhindert jetzt zusätzlich veraltete Freigaben für cURL-Share, GD und Fileinfo in `app/` und `public/`. Der Laufzeittest prüft die drei KI-Transportmethoden mit synthetischen HTTP-Antworten und echten cURL-Objekten sowie die GD-Kachelkomposition pixelgenau einschließlich Fehlerfallbacks; er verwendet weder externe Anfragen noch den Dateicache der Anwendung. Deprecations lassen diesen Test fehlschlagen. Der Systemtest prüft die bestehende View, Controller-Anbindung und den Zugang über „Voraussetzungen prüfen“ in den Backup-Einstellungen; ein früherer persönlicher Menüeintrag wird nicht vorausgesetzt. Diese Prüfungen sind keine Freigabe für spätere PHP-Versionen.

### Empfohlene PHP-Grenzen

Die Werte müssen zum tatsächlichen Datenvolumen passen:

```ini
memory_limit = 256M
upload_max_filesize = 32M
post_max_size = 40M
max_execution_time = 120
max_input_vars = 10000
```

`max_input_vars` begrenzt die Zahl der Formularwerte je Anfrage. PHP verwirft darüber hinausgehende Werte ohne Fehler; große Bausteinformulare (z. B. Intermodal mit vielen Relationen, rund 50–60 Werte je Relation) überschreiten 1.000 schnell. Produktiv auf 10.000 gesetzt (Plesk → Domain → PHP-Einstellungen, Nutzerangabe 13.11.2026). Wird ein Formular trotzdem zu groß, hält der Browser das Absenden an, und der Server lehnt abgeschnittene Anfragen mit HTTP 413 ab, ohne zu speichern ([Details](formular-feldgrenze.md)).

PDF-Erzeugung und große Importe können mehr Laufzeit benötigen. Cronjobs laufen über CLI-PHP und dürfen nicht an niedrigen Web-Timeouts hängen.

### Ausschreibungs-Dokumentupload – Erweiterung 08.10.2026

Anwendungsgrenze auf 64 MiB je Dokument erhöht; Mehrfachupload weiterhin 20 Dateien / 64 MiB insgesamt. Sieben Dateien zum Nutzerupload bereitgestellt, noch keine produktive Abnahme. Die unten dokumentierten PHP-Grenzen von 72M bieten die erforderliche Multipart-Reserve. Details, unveränderte Sondergrenzen und Uploadliste: [64-MiB-Dokumentupload](ausschreibungen-64mb.md).

### Ausschreibungs-Mehrfachupload – Betriebsprüfung 06.10.2026

Der Dokumentupload erlaubt bereits bis zu 20 Dateien, jeweils maximal 20 MiB und zusammen maximal 64 MiB. Die Dateianzahl war nicht die Ursache des gemeldeten Abbruchs: Das Serverprotokoll belegte drei abgewiesene POST-Anfragen mit 33.626.981 Byte bei `post_max_size=32M`. PHP verwirft dabei auch die Formularfelder, wodurch im Browser die allgemeine Meldung „Der Upload konnte nicht bestätigt werden“ erscheinen kann.

Der Nutzer hat die PHP-Grenzen in Plesk zunächst auf 64M und anschließend auf 72M erhöht. Auf `/system/settings/upload-info` wurden am 06.10.2026 um 08:57 Uhr sowohl `upload_max_filesize=72M` als auch `post_max_size=72M` im laufenden Webbetrieb bestätigt. Keine zusätzliche `.user.ini` bereitgestellt und keine Anwendungsdatei geändert. Die engeren fachlichen Grenzen des Dokumentuploads bleiben wirksam.

Isolierter PHP-CGI-Nachweis mit synthetischen Multipart-Anfragen: elf Dateien zu je 3 MiB werden bei 32M verworfen; bei 64M kommen elf bzw. zwanzig Dateien einschließlich der Formularfelder vollständig und ohne Uploadfehler an. Das ist ein Nachweis der PHP-Übertragungsgrenze, kein produktiver Speicher-/Uploadtest. Der erneute Upload der betroffenen Originaldateien bleibt offen.

`post_max_size` umfasst zusätzlich die Multipart- und Formularinformationen. Die jetzt bestätigten `72M` bieten die nötige Reserve für volle 64 MiB reine Dateidaten; passende Webserver-/Proxygrenzen bleiben Voraussetzung. `max_file_uploads` muss mindestens 20 betragen; dieser Wert wurde produktiv noch nicht ausgelesen. Die Plesk-Einstellungen bleiben die Konfigurationsquelle. Keine Migration und kein Codeupload erforderlich. Eine spätere Rücknahme auf 32M würde größere Mehrfachuploads erneut verhindern.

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

### Plesk: eingerichtete ModSecurity-Ausnahme

Am 06.10.2026 vom Nutzer als **bereits eingestellt** bestätigt:

```apache
<IfModule mod_security2.c>
	SecRule REMOTE_ADDR "@ipMatch 80.122.187.245,80.122.187.246,81.28.132.94" \
	"id:1000001,phase:1,pass,nolog,ctl:ruleEngine=Off"
</IfModule>
```

Die Regel mit ID `1000001` nimmt Anfragen der drei genannten Quell-IP-Adressen von der ModSecurity-Regelprüfung aus. Der dokumentierte Einrichtungsstatus beruht auf der Nutzerbestätigung; eine zusätzliche technische Prüfung oder Änderung der Plesk-Konfiguration wurde im Rahmen dieser Dokumentation nicht vorgenommen.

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
