# Sicherheit, Notfälle und Störungsbehebung

## NIS2 in Entwicklung und Betrieb

Seit Nutzerauftrag vom 10.10.2026 ist die Berücksichtigung von NIS2 eine verbindliche projektweite Entwicklungsvorgabe in `AGENTS.md`. Für jedes betroffene Arbeitspaket sind Sicherheitsanforderungen, Maßnahmen, Wirksamkeitsprüfungen und offene Punkte nachvollziehbar festzuhalten.

Die rechtliche Betroffenheit ist je Betreiber beziehungsweise Mandant anhand der geltenden nationalen Umsetzung zu klären. Verantwortliche, Schulungen, Risikoentscheidungen sowie Vorfallbewertung, Meldewege und anwendbare Meldefristen müssen organisatorisch festgelegt sein; Software allein erfüllt diese Pflichten nicht. Diese Regelaufnahme enthält keine abgeschlossene Betroffenheits- oder Konformitätsprüfung und verändert keine produktiven Funktionen.

Offizielle Quellen: [NIS2-Richtlinie (EU) 2022/2555, Artikel 20, 21 und 23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de); für Österreich [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). Für konkrete Entscheidungen jeweils aktuelle Fassung, Anwendungsbereich und Übergangsbestimmungen prüfen.

Technische Bestandsaufnahme vom 10.10.2026 mit Befunden, Empfehlungen und offenen organisatorischen Punkten: `_docs/nis2-pruefung-2026-10-10.md`. Sie ist keine Konformitätsbestätigung.

Das [Konzept für NIS2-Sicherheitsprüfungen](../_docs/nis2-sicherheitspruefungen-konzept.md) vom 12.10.2026 beschreibt geplante externe Prüfungen, Nachweise und deren Verwaltung in den Einstellungen. Status: Konzept zur Abstimmung; kein aktivierter Prüfbereich und keine Freigabe produktiver Angriffstests. Zuständigkeiten, Testumfang und Aufbewahrung sind vor Umsetzung festzulegen.

## DB-Passwort in PDO-Fehlerprotokollen (10.10.2026)

`Database::pdo()` übergibt `DB_PASSWORD` an `AuditedPDO::__construct()`. Dessen eigener Passwortparameter muss mit `#[\SensitiveParameter]` markiert sein; die Kennzeichnung des nativen PDO-Konstruktors schützt den überschriebenen Konstruktor nicht. Bei aktivierten Trace-Argumenten konnte insbesondere `PublicErrorReference::record()` über `(string)$error` das Passwort protokollieren. Der Patch ergänzt ausschließlich dieses Attribut; Parameternamen, Werte, Defaults, Optionen und Audit-Verhalten bleiben erhalten. Grundlage: [PHP-Dokumentation zu SensitiveParameter](https://www.php.net/manual/en/class.sensitiveparameter.php). Die projektseitig vorgeschriebene PHP-Version 8.5 unterstützt das Attribut.

Prüfnachweise in isolierter Arbeitskopie mit PHP 8.5.7:

- `php -l app/Core/AuditedPDO.php` und `php -l tests/audited_pdo_sensitive_password_test.php`: bestanden; Laufzeitdiff genau eine Parameterkennzeichnung.
- `php tests/audited_pdo_sensitive_password_test.php`: vor dem Patch erwarteter Fehler „Wrapper exposes password in trace arguments“, danach bestanden. Aktivierte Trace-Argumente, einfache und Sonderzeichen-Passwörter, positionale und benannte Aufrufe, fehlender Treiber, ungültiges SQLite-Ziel und lokaler MySQL-Verbindungsfehler. Kontrolliert Trace-Argumente, Exception-Text und den tatsächlichen Logger `PublicErrorReference`; erfolgreiches SQLite mit null/leeren/gesetzten Passwörtern, Standardoptionen, vorbereiteten Abfragen und AuditedPDOStatement ebenfalls geprüft. Ausschließlich synthetische Zugangsdaten, keine produktive Datenbankverbindung.
- `php tests/audit_sensitive_params_test.php`, `php tests/audit_offer_settings_sensitive_test.php`, `php tests/audit_url_redaction_test.php`, `php tools/check-class-imports.php` und `php tests/php_runtime_policy_test.php`: bestanden. Unabhängige Patchprüfung ohne konkreten Bypass- oder Regressionsbefund.
- Offen: `php tests/audited_pdo_last_insert_id_test.php` scheitert unverändert bereits im Ausgangsstand an der statischen Erwartung von `lastInsertIdForTable('tenders')` im TenderController; der Aufruf liegt mittlerweile im TenderWriteService. Keine Änderung dieses fremden Tests im Sicherheitspaket.
- Blockiert: zusätzliche native MariaDB-Regression `php tests/global_mail_footer_audited_create_mariadb_test.php`; lokale Testinstanz nicht erreichbar. Start mit `bash tools/local-test/mariadb.sh start` scheitert an fehlenden Systemtabellen `mysql.db`/`mysql.plugin`. Kein Neuaufbau oder Löschen fremder Testdaten. Vollständige Regression bleibt bis zur verfügbaren Testinstanz und Klärung des vorhandenen statischen Tests offen.

Bereitstellung: Laufzeitdatei **`app/Core/AuditedPDO.php`** gezielt durch den Nutzer hochladen. Regressionstest und die beiden aktualisierten Handbuchdateien gehören zur lokalen Übergabe. Keine Migration, Aktivierungseinstellung oder Änderung an Oberflächen/Rechten. Vor Übernahme lesender SFTP-Abgleich: Serverdatei identisch zum gesicherten lokalen Ausgangsstand (SHA-256 `1c7a2261771ba47029edf8cdafd873eabff0530f283a51ae17986616f9b3d4e3`); bestehende parallele Änderungen erhalten. Kein Agenten-Upload und keine produktive Abnahme. Nach Nutzerupload geladenen PHP-Stand und regulären Betrieb lesend prüfen; keinen produktiven Verbindungsausfall zur Probe auslösen. Für einen nötigen Dateirückbau aktuellen Serverstand sichern und zwischenzeitliche Änderungen erhalten; Entfernung des Attributs würde die Lücke wieder öffnen, ein Datenbank-Restore ist nicht erforderlich.

NIS2-Bezug: Secret-Schutz, sichere Wartung, Schwachstellenbehandlung und nachgewiesene Wirksamkeit gemäß Art. 21 der oben verlinkten Richtlinie. Österreichische Einordnung anhand des offiziellen RIS zum NISG 2026 einschließlich § 51 geprüft; rechtliche Betroffenheit und organisatorische Pflichten bleiben betreiberbezogen offen und sind keine Voraussetzung für diese technische Geheimnisschutzkorrektur. Keine Konformitätsbehauptung. Die Betriebsverantwortlichen müssen vorhandene Logs und deren Zugriffskreis auf frühere Offenlegung prüfen; bei tatsächlichem Klartextvorkommen Passwort koordiniert rotieren, Logkopien kontrolliert behandeln und Vorfall-/Meldepflichten bewerten. Der Patch entfernt keine bereits gespeicherten Geheimnisse; keine Rotation oder Loglöschung in diesem Auftrag vorgenommen.

## Schutzprinzipien

- Produktionsbetrieb nur über HTTPS.
- Webroot ausschließlich `public/`; interne Verzeichnisse nie direkt ausliefern.
- Persönliche Adminzugänge, MFA und kleinste erforderliche Rollen.
- Secrets nur in `.env`, geschützten Konfigurationsdateien oder vorgesehenen verschlüsselten Datenfeldern.
- Keine Secrets in Git, Logs, Tickets, Screenshots oder Dokumentation.
- Vor Änderungen Backup und Rückweg festlegen.
- Öffentliche Links und Cron-/Webhook-Endpunkte als sicherheitsrelevant behandeln.

## Globale Sysadmin-Gerätepflicht – 10.10.2026

Unter **Einstellungen → Wenzel Standort-IP-Adressen → Sysadmin-Geräteauthentifizierung** kann ein aktiver Sysadmin die globale zusätzliche Gerätepflicht ein- und ausschalten. Standard ist aktiviert: Gerätebeleg auch im Firmennetzwerk, keine Umgehung durch individuelle Ausnahme oder Browser-Testzugang. Ausgeschaltet gelten die bisherigen Benutzer-/Standortregeln. Änderungen wirken beim nächsten geschützten Zugriff auch auf laufende Sitzungen und werden atomar mit Akteur und Vorher-/Nachherwert protokolliert. Vor Bereitstellung verfügbare registrierte Sysadmin-Geräte sicherstellen und offene Arbeit speichern. Keine automatische Gerätefreigabe.

Lokal geprüft und für den Nutzerupload bereitgestellt; produktive Aktivierung und Abnahme offen. Betrieb, Uploadumfang, Wiederherstellung, Tests und NIS2-Grenzen: [Sysadmin-Geräteauthentifizierung](sysadmin-geraeteauthentifizierung.md). Sicherheitsverantwortliche bewerten Abschaltungen und mögliche Authentifizierungsvorfälle; die technische Einstellung ersetzt keine organisatorischen Pflichten oder erforderlichen Meldungen.

## Globale Sysadmin-Regel

Seit 30.09.2026 gilt auf ausdrücklichen Nutzerauftrag: **Aktive globale Sysadmins haben Vollzugriff auf alle Bereiche, Funktionen und Datensätze aller Mandanten.** Einzelrechte, Mandantenmitgliedschaften, Verwaltungsdelegationen, persönliche Verweigerungen und Angebotszuordnungen schränken diese Rolle nicht ein. Die Regel ist auch für neue Funktionen in `AGENTS.md` verbindlich. Superadmin und normale Benutzer behalten ihre bisherigen Rechte.

`App\Auth\SysadminAccess` prüft den aktiven Kontostatus und die aktuelle globale Rolle über Code oder Name `sysadmin`, ohne Sitzungs-Cache oder zusätzliche gespeicherte Grants. `Auth::isSysadmin()` und `TenantAdministrationAuthority` verwenden diese Prüfung. Mandantenzugang, Arbeitsmandanten, Datenstufen, Angebotsaktionen/-objekte, eingebettete SQL-Lesefilter, Mail-/Nummernkreisverwaltung und Kundenbetreuer-Anforderungsprüfung berücksichtigen dieselbe Autorität. Rollenentzug oder Kontosperre wirken beim nächsten Zugriff; Speicherabläufe prüfen erneut innerhalb ihrer Transaktion.

Vollzugriff ersetzt keine erfolgreiche Anmeldung, Geräteprüfung, CSRF-/Formularprüfung, Versionsprüfung oder fachliche Freigabe-/Statusprüfung. Rollenansicht und Impersonation behalten ihre bewusste Einschränkung. Datensätze werden weiter mit ihrem tatsächlichen Mandanten geladen; ein Angebot aus Mandant B wird nicht als Angebot von A akzeptiert. Die Hostzuordnung, ausdrücklich gewählte Arbeitsmandanten sowie technische Betriebsfreigaben (`access_enabled`, `is_ready`, Bereichs-/Aktionsaktivierung und Feature-Schalter) bleiben wirksam. Sysadmins können sich auf registrierten Einstiegsdomains auch ohne freigegebenen Arbeitsmandanten zur Administration anmelden; unbekannte oder manipulierte Hosts bleiben gesperrt. Sie administrieren auch noch nicht operativ freigegebene Mandanten. Die neue Regel aktiviert keine abgeschalteten Abläufe und versendet keine Nachrichten.

### Bereitstellung und Rückbau

Den zusammengehörigen Berechtigungsstand mit `SysadminAccess`, Auth-/Mandantenadaptern, Resolvern, Filtern, Arbeitsplatz- und Einstellungsdiensten bereitstellen. Zuvor reguläre Migrationsvorschau und Sicherung durchführen; Migration `366_global_sysadmin_actors.sql` im regulären Runner ausführen. Sie ersetzt nur die Mitgliedschafts-Fremdschlüssel der Angebotsersteller und der handelnden Benutzer in internen Versand-/Benachrichtigungsprotokollen durch Fremdschlüssel auf `users`. Angebots-/Mandantenbezug, Empfängerreferenzen und historische Zeilen bleiben erhalten. So können Sysadmins ohne künstliche Mitgliedschaft handeln. Vorhandene optionale Tabellen werden angepasst; fehlen sie beim Lauf, die wiederholbare SQL-Migration nach ihrer späteren Einrichtung nochmals ausführen. Es werden keine Rollen, Benutzer, Mitgliedschaften, Einstellwerte oder Freigaben angelegt.

Code-Rückbau ist möglich; die Benutzer-Fremdschlüssel können bestehen bleiben. Eine Rückkehr zur alten Mitgliedschaftsreferenz setzt voraus, dass sämtliche historischen Akteure eine passende Mitgliedschaft besitzen. Keine Protokolle löschen oder dafür pauschale Mitgliedschaften erzeugen. Reguläre Benutzerzugriffe bleiben durch die Anwendungsprüfungen begrenzt.

Lokal geprüft, noch nicht produktiv bereitgestellt. `tests/sysadmin_global_access_mariadb_test.php` prüft die zentrale Regel einschließlich aller registrierten Angebotsaktionen, Rollen-Code/-Name, Filter, persönliche Sperren, Rollenansicht, Rollenentzug, gesperrte Konten, technische Sperren und wiederholbare Migration. 27 gezielte MariaDB-Regressionsprogramme für globale und normale Rechte, Kunden/Leads/Ausschreibungen, Angebote, Arbeitsmandanten, Mail, Administration und Lookup-/Exportabläufe liefen mit ausdrücklichen Abschlussnachweisen durch. Die Login-Regression prüft zusätzlich den Administrationszugang ohne operativen Arbeitsmandanten. Die Lookup-/Export-Testfixture erhielt den inzwischen erforderlichen synthetischen Gerätebeleg, damit der Test nicht vorzeitig am Login endet. Keine vollständige Testsuite oder authentifizierte Produktivprüfung; in diesem Arbeitspaket keine Oberflächenänderung.

## Passwortanmeldung bei aktivem Microsoft-365-Login (23.11.2026)

- Nutzerentscheidung 23.11.2026: Ist „Microsoft 365 Login aktivieren“ (`auth_m365_enabled=1`) eingeschaltet, nimmt der Server Passwortanmeldungen nur noch von **aktiven globalen Sysadmins** an (Notzugang bei Microsoft-Ausfall). Alle anderen Konten werden auch mit korrektem Passwort abgewiesen. Gilt systemweit für alle Mandanten und Domains.
- Prüfung erst nach korrektem Passwort, live über `App\Auth\SysadminAccess` innerhalb der Login-Transaktion (`App\Auth\PasswordLoginPolicy`). Die Meldung bleibt die allgemeine Fehlermeldung, damit keine Rückschlüsse auf Konten oder Rollen möglich sind. Protokoll: `login.password_blocked_m365` in `audit_logs`. 2FA, Geräteprüfung und Drosselung bleiben unverändert; die Loginseiten sind optisch unverändert.
- Notfall: Fällt Microsoft 365 aus, meldet sich ein aktiver Sysadmin mit Passwort an (`/system/login/password`). Voraussetzung: mindestens ein aktiver Sysadmin mit gesetztem Passwort und – bei aktiver Sysadmin-Gerätepflicht – registriertem Gerät (Stand 23.11.2026: 1 aktiver Sysadmin mit Passwort; Geräteregistrierung nicht geprüft). Ist das nicht möglich, die Einstellung nur über den genehmigten Datenbankweg abschalten.
- NIS2-Bezug: Zugriffskontrolle/MFA (Art. 21). Keine Konformitätsbehauptung.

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


## Originalmail-Import: ungeklärtes Speicherergebnis (19.10.2026)

Der vorbereitete Mandantenpfad behält die EML-Datei bei ungeklärtem Commit-Ausgang. Vor erneutem Import Dokumentdatensatz, atomaren Auditbeleg `offer.source_mail.saved`, Request-Key und Datei-Prüfsumme abgleichen; keine pauschale Datei- oder Datenbankrücksicherung. Verantwortlich ist die bestehende Administration; echte Mandanten-/Postfachabweichungen nach dem betrieblichen Vorfallverfahren bewerten. Gemeinsame Sicherung von Datenbank und Originalmail-Ablage sowie erforderliche Belegaufbewahrung beachten. Paketstatus, konkrete Nachweise und Klärungsschritte: [Angebots-Originalmail](angebots-originalmail-mandanten.md). Der neue Importweg ist noch nicht produktiv aktiviert oder abgenommen.

## Frachtdaten-Konverter (27.10.2026)

Wenzel-Tool mit geschützten Kundenvorlagen, benutzer-/mandantengebundener Datenbankspeicherung und Originaldateien unter `storage/freight_converter/`. Datenbank und Dateiverzeichnis gemeinsam sichern; Wiederherstellung über Metadaten/SHA-256 prüfen. Administration verantwortet Aufbewahrung, Speicherüberwachung, Freigabe und Löschverfahren; Protokolle und Originale werden nicht automatisch gelöscht. Bei unbekanntem COMMIT-Ausgang geschützte Dateien erhalten und mit Metadaten/Ereignissen abgleichen. Neue Konverterdaten werden nicht dauerhaft im Browser gespeichert; alte eindeutig zuordenbare Browserdaten werden erst nach bestätigter DB-Übernahme entfernt. Exportprotokolle belegen die CSV-Bereitstellung, nicht einen abgeschlossenen shipping.NET-Import. Parserbibliotheken bei Sicherheitsmeldungen aktualisieren und synthetisch gegen CSV/Originalansicht prüfen. Migration, Uploadumfang, Prüfungen und offene produktive Abnahme: [Frachtdaten-Konverter](frachtdaten-konverter.md).

Vorlagenpflege: Wenzel-Administratoren (explizite Mandantenrolle `admin`) und globale Sysadmins ändern gemeinsame Vorlagenwerte, alle Konverter-Benutzer dürfen lesen. Revisionskonflikte erhalten offene Eingaben. Änderungen/Rücksetzen sind atomar mit Akteur und Vorher-/Nachherwerten protokolliert; ausführbare Spezialparser bleiben im geprüften Anwendungspaket. Bei fehlerhaften fachlichen Vorgaben gezielt die betreffende Vorlage zurücksetzen, historische Exportereignisse erhalten. Tabelle `freight_converter_templates` gemeinsam mit den Ereignissen sichern; die ursprüngliche JSON-Definition gehört zur gesicherten Anwendungsversion.
