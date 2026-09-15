# Sicherheit, Notfälle und Störungsbehebung

## Schutzprinzipien

- Produktionsbetrieb nur über HTTPS.
- Webroot ausschließlich `public/`; interne Verzeichnisse nie direkt ausliefern.
- Persönliche Adminzugänge, MFA und kleinste erforderliche Rollen.
- Secrets nur in `.env`, geschützten Konfigurationsdateien oder vorgesehenen verschlüsselten Datenfeldern.
- Keine Secrets in Git, Logs, Tickets, Screenshots oder Dokumentation.
- Vor Änderungen Backup und Rückweg festlegen.
- Öffentliche Links und Cron-/Webhook-Endpunkte als sicherheitsrelevant behandeln.

## Schlüssel und Rotation

| Schlüssel | Wirkung | Rotationshinweis |
| --- | --- | --- |
| `APP_KEY` | Basis für mehrere verschlüsselte Anwendungsdaten und Backup-Reporting | nicht direkt austauschen; zuerst Abhängigkeiten migrieren oder Verbindungen neu aufbauen |
| `TOTP_ENCRYPTION_KEY` | optional dedizierter TOTP-Schlüssel | Rotation benötigt kontrollierte Neuverschlüsselung aller Secrets |
| `CUSTOMER_DOCUMENT_PDF_PASSWORD_KEY` | Verschlüsselung des PDF-Owner-Passworts | nur mit Migrationsplan rotieren |
| System-Cron-Schlüssel | Authentisierung aller Anwendungscronjobs | danach jeden Plesk-/Cron-Eintrag sofort aktualisieren |
| Entra Client Secrets | OAuth-Anwendungen | überlappend erneuern, Verbindung testen, altes Secret danach entfernen |
| `rclone.conf`-Token | OneDrive-Zugriff | im selben Hostkonto erneuern und Backup-Test durchführen |

Das zentrale `auth_m365_client_secret` für Login/persönliche Verbindungen ist historisch als geschützter Einstellwert, aber nicht in derselben verschlüsselten Form wie das Systemmail-Secret gespeichert. Datenbankzugriff besonders beschränken. Systemmail-Secret und neue persönliche Tokens sind verschlüsselt; Legacy-Kalendertokens können Altbestände im Klartext enthalten.

## Sicherheitsheader und Sessions

Anwendung und `.htaccess` setzen unter anderem `SAMEORIGIN`, `nosniff`, Referrer-/Permissions-Policy und HSTS bei HTTPS. CSP erzwingt `base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'`. Die Ressourcenrichtlinie mit `script-src 'self' 'unsafe-inline'` bleibt Report-Only. Das ist kein vollständiger XSS-Schutz: Inline-Skripte und Ereignisattribute müssen vor einer strikten Skriptrichtlinie auf externe Assets beziehungsweise Nonces umgestellt werden. Es gibt derzeit keinen zentralen CSP-Report-Empfänger. Session-Cookies sind HttpOnly, SameSite=Lax und bei erkannter HTTPS-Verbindung Secure.

Direkte Login-, 2FA- und Geräteprüfseiten zeigen auch bei gesetztem `APP_DEBUG` keine Exception-Details. Benutzer erhalten eine `AUTH-…`-Fehlerreferenz; der Stacktrace liegt ausschließlich im geschützten PHP-Fehlerlog. Diese lokale Protokollierung versendet keine zusätzliche E-Mail. Die direkten CSRF-Funktionen sind nur noch Adapter der gemeinsamen Klasse `App\Security\Csrf`. Leere, falsche und nicht skalare Tokens werden abgelehnt, einschließlich URL-kodierter Login-Pfade. Die Ausnahme für vollständig abgelaufene geschützte Admin-Sitzungen dient ausschließlich dem Rücksprung zur Anmeldung und gilt nicht für Authentifizierungsseiten oder laufende 2FA-/Geräteprüfungen.

## Kontaktbilder, Signaturen und Kundenlogos

`CustomerContactImageService` prüft die tatsächliche Dateigröße und den Dateiinhalt. SVGs werden vor Ablage mit `SvgSanitizer` bereinigt; Rasterbilder müssen zum angegebenen Bildformat passen. Neue Dateien liegen weiterhin unter `storage/contacts` beziehungsweise `storage/customers/logos`, mit Verzeichnisrechten 0750 und Dateirechten 0640. PHP/PDF-Verarbeitung benötigt Lesezugriff, PHP benötigt Schreibzugriff sowie DOM und fileinfo.

Die Kontakt-Asset-Route und CustomerLogoService bereinigen auch bestehende SVGs beim Ausliefern und setzen eine skriptlose Sandbox-CSP. Für direkt vom Webserver ausgelieferte SVGs setzen beide `.htaccess` dieselbe Sandbox: `sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src data:`. Bestehende Dateien werden nicht auf dem Datenträger umgeschrieben. Bei direkter Auslieferung durch nginx oder einen CDN müssen die entsprechenden Header dort gesetzt und Caches geleert werden; Apache-Regeln wirken dort nicht automatisch. Externe SVG-Ressourcen und SVG-Skripte sind damit gesperrt. Der Webroot bleibt `public/`; `storage` darf nicht pauschal öffentlich freigegeben werden.

## Kundenschlüssel unter APP_KEY schützen

Seit dem Sicherheitsupdate vom 15.09.2026 wird kein neuer Klartextschlüssel in `offer_settings` erzeugt. Neue Installationen leiten den Schlüssel ausschließlich aus `APP_KEY` ab. Ein vorhandener 32-Byte-Schlüssel unter `customer_request_access_crypto_secret` bleibt für die Kompatibilität erhalten, wird aber mittels AES-256-GCM unter einem kontextgebunden aus `APP_KEY` abgeleiteten Schlüssel verschlüsselt (`wrapped:v1:…`). Dies erhält Kundencodes und deren Suchhashes sowie bestehende Microsoft-Tokens, HMRC-Zugangsdaten, Portalpasswörter und weitere davon abgeleitete Daten. Es ist eine Schlüsselverpackung, keine Neuverschlüsselung aller Nutzdaten.

Ein gültiger, dauerhaft gesicherter `APP_KEY` mit mindestens 32 Zeichen und OpenSSL sind vor der Bereitstellung zwingend. Fehlende/falsche Schlüssel und beschädigte Datenbankwerte werden abgelehnt; es gibt keine automatische Ersatzschlüsselerzeugung. Die Umstellung erfolgt beim ersten Zugriff oder kontrolliert mit `php tools/protect-customer-access-key.php`. Gleichzeitige Zugriffe verwenden einen bedingten Update und lesen den gespeicherten Wert erneut. Der Update wird nicht mit seinen Klartextparametern ins Anwendungs-SQL-Audit kopiert.

`APP_KEY` getrennt von Datenbankexporten sichern und bei Deployments beibehalten. Frühere Backups, Datenbank-/Binärlogs und etwaige historische Auditdaten können den alten Klartextschlüssel enthalten; diese Bestände werden nicht automatisch bereinigt. Alte Anwendungsversionen verstehen das neue Format nicht: kein reiner Code-Rollback nach der Schlüsselumstellung. Vorgehen und Rückweg stehen im [Deployment-Handbuch](05-deployment-und-updates.md). Eine spätere Rotation von `APP_KEY` erfordert die kontrollierte Neuverpackung mit altem und neuem Schlüssel; nicht einfach den Umgebungswert austauschen.

Wenn TLS am Reverse Proxy endet, muss HTTPS für PHP korrekt signalisiert werden; sonst können Basis-URLs und Secure-Cookies falsch sein. Trusted-Proxy-Konfiguration hostseitig sauber lösen, nicht durch Deaktivieren von Cookie-Schutz.

## Vorfall: Verdacht auf Secret-Abfluss

1. Schreibzugriffe und betroffene Integration begrenzen; Beweise/Logs sichern.
2. Art des Secrets bestimmen: DB, APP_KEY, Entra, Shared Mailbox, SMTP, rclone, Cron oder externer Connector.
3. Betroffene Tokens/Secrets beim Anbieter widerrufen beziehungsweise rotieren.
4. Bei `APP_KEY`-Abfluss nicht nur die Datei ändern: alle davon abgeleiteten verschlüsselten Daten und Tokens als kompromittiert behandeln.
5. Sessions und gegebenenfalls Benutzerkennwörter/MFA zurücksetzen.
6. Audit-/Mail-/Microsoft-Logs prüfen, ohne Tokens weiterzugeben.
7. Wiederanlauf testen und Vorfall dokumentieren.

## Vorfall: Anwendung nicht erreichbar

In dieser Reihenfolge prüfen:

1. DNS und TLS
2. Hosting-/Plesk-Status, Webserver und PHP-FPM
3. Webroot auf `public/` und Rewrite-Konfiguration
4. PHP-Version/Erweiterungen und `vendor/autoload.php`
5. `.env`, Datenbankverbindung und freier Speicher
6. PHP-/Webserver-Fehlerlog
7. letzter Deployment-/Migrationsstand

`APP_DEBUG` in Produktion nicht aktivieren. Fehlerdetails nur in geschützter Umgebung oder Logs untersuchen.

## Vorfall: HTTP 500 nach Update

- `php -l` auf geänderten PHP-Dateien
- `composer install --no-dev --prefer-dist --optimize-autoloader`
- `php tools/migrate.php status --check`
- Schreibrechte auf `storage`, `tmp`, Importpfade
- OPcache/PHP-FPM neu laden
- konkrete Fehlerreferenz und Serverlog prüfen
- bei DDL-Fehlern tatsächliches Schema prüfen; Migration nicht blind wiederholen

## Vorfall: PDF fehlerhaft oder leer

- mPDF/FPDI aus `vendor/` vorhanden
- `mbstring`, `dom`, `gd`, `fileinfo` und genügend `memory_limit`
- `tmp/` und PHP-Temp beschreibbar
- Briefpapier-PDF vorhanden, lesbar und nicht beschädigt
- bei mehreren Firmen richtige Firmenzuordnung und Seite-1-/Folgeseitenvorlage prüfen
- Fonts unter `storage/fonts/montserrat/`
- PDF mit und ohne Anhänge testen

## Vorfall: Mails fehlen

- aktuellen Transport in `/admin/settings/mail` prüfen
- Testmail senden und Mailprotokoll lesen
- bei SMTP: DNS, Port, STARTTLS, SMTP AUTH und Credentials
- bei Graph-Systemmail: verbundene Adresse, Secret-Ablauf und `SendAsDenied`
- bei Benutzerpostfach: getrennte persönliche Verbindung und Scopes prüfen
- Spam/Quarantäne, SPF, DKIM und DMARC in Microsoft 365 prüfen
- Archiv-BCC und User-Kopie als zusätzliche Empfänger berücksichtigen

## Vorfall: Datenbank oder Dateien beschädigt

- Anwendung in Wartungszustand bringen beziehungsweise Schreibzugriffe stoppen
- aktuellen Zustand zusätzlich sichern, bevor repariert wird
- gewünschte Backup-Vierergruppe und SHA-256 prüfen
- Wiederherstellung zuerst isoliert testen
- Datenbank und `storage` müssen zueinander passen; nur einen Teil zurückzusetzen kann Referenzen brechen
- nach Restore unveränderte Schlüssel verwenden und alle Integrationen prüfen

## Aufbewahrung und Datenschutz

WeConnect enthält personenbezogene Kontakte, Kommunikation, Angebote, Ausschreibungen, Dokumente und Umsätze. Lösch-, Aufbewahrungs- und Auskunftsprozesse müssen organisatorisch definiert sein. Technische Archive und Backups dürfen keine unbegrenzte Schattenaufbewahrung erzeugen.

Besonders beobachten:

- `audit_logs` und `change_logs`
- Mailtexte und Originalmails
- Lead-/Kunden-/Ausschreibungsdokumente
- öffentliche Zugriffsprotokolle
- Importrohdatensätze
- OneDrive-Sicherungen

## Weiterführend

Die detaillierte Befundliste befindet sich in `_docs/security-risiken.md`. Sie ist bei Sicherheitsänderungen gemeinsam mit diesem Kapitel zu aktualisieren.
