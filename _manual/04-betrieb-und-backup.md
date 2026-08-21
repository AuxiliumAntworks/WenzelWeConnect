# Betrieb, Cronjobs und Backups

## Tägliche und wöchentliche Kontrollen

Täglich beziehungsweise automatisiert:

- HTTP-Verfügbarkeit und TLS-Ablauf
- PHP-/Webserver-Fehlerquote
- Cronstatus und letzte erfolgreiche Läufe
- fehlgeschlagene Mail-, Import- und Microsoft-Graph-Vorgänge
- freier Speicher in Projekt, Datenbank, Temp- und Backupbereich
- Backupbericht an `weconnect@wenzel-logistics.com`

Wöchentlich:

- `/admin/system/compatibility` und `/admin/system`
- ausstehende Migrationen
- OneDrive-Aufbewahrung und vollständige Vierergruppen pro Sicherung
- Wachstum von `change_logs`, `audit_logs`, `revenue_facts`, Uploads und PDF-Archiven
- Microsoft-Verbindungen mit `error`/`reconnect`

Mindestens quartalsweise eine vollständige Wiederherstellung in isolierter Umgebung testen.

## Cronjobs

Alle Anwendungscronjobs verwenden einen gemeinsamen System-Cron-Schlüssel. Er wird unter `/admin/system/cron-jobs` verwaltet. Schlüssel nie in URLs oder Webserver-Access-Logs verwenden; bevorzugt direkte CLI-Aufrufe über Plesk „PHP-Skript ausführen“.

Aktueller Sollplan:

| Aufgabe | Skript | Zeitplan |
| --- | --- | --- |
| Kalenderabgleich | `public/cron/lead-calendar-sync/index.php` | `*/5 * * * *` |
| Adressbuch-Queue | `public/cron/customer-contact-address-book-sync/index.php` | `* * * * *` |
| Newsletter-Versandqueue | `public/cron/newsletters-process/index.php` | `* * * * *` |
| MSSQL-Adressjobs | `public/cron/mssql-address-jobs/index.php` | `* * * * *` |
| Kontaktdaten-Prüfung | `public/cron/contact-data-completion/index.php` | `15 3 * * *` |
| Monatliche UID-/VAT-Prüfung | `public/cron/monthly-vat-check/index.php` | `*/5 * * * *` |
| BMD-UID-Import | `public/cron/address0-bmd-import/index.php` | `*/5 * * * *` |
| Umsatzimport | `public/cron/revenue-import/index.php` | `*/15 * * * *` |
| Außendienst-Reminder | `public/cron/sales-reminders/index.php` | `0 7 * * *` |

### Newsletter-Versandqueue

Newsletter werden nach der Freigabe nicht im Browser vollständig versendet, sondern als einzelne Zustellungen in `newsletter_deliveries` eingereiht. Der Queue-Lauf verarbeitet die älteste aktive Kampagne und beachtet immer das globale rollierende Stundenlimit.

- Administration: `/admin/settings/newsletters`
- Standard: 100 E-Mails pro Stunde, 10 E-Mails pro Queue-Lauf
- Empfohlenes Intervall: jede Minute
- Authentisierung: gemeinsamer System-Cron-Schlüssel als `Authorization: Bearer …` oder `X-Cron-Key`
- Status: Newsletter-Übersicht und `cron_status_newsletter_queue`

Der URL-Parameter `key` bleibt technisch kompatibel, soll wegen möglicher Access-Logs im Betrieb aber nicht verwendet werden. Bei einem Fehler bleiben nicht verarbeitete Zustellungen in der Queue; ein neuer Lauf setzt die Verarbeitung fort. Abmeldungen werden in `newsletter_suppressions` global gespeichert und vor jedem Kampagnenversand berücksichtigt.

Kampagnen können als klassischer Newsletter, kompakter Newsletter oder Info-Mail erstellt werden. Newsletter enthalten immer den technischen Abmeldelink und beachten die globale Sperrliste. Info-Mails besitzen keinen Abmeldelink und sind ausschließlich für notwendige, reguläre Information vorgesehen. Alle Designs können definierte Kunden-/Excel-Listen oder direkte Empfänger verwenden. Kampagnenanhänge liegen außerhalb des Webroots unter `storage/newsletters/<Kampagnen-ID>/`; maximal fünf Dateien, 15 MB je Datei und 30 MB je Kampagne. Dieses Verzeichnis muss in Backup und Restore enthalten sein.

Header, Footer, Logoanzeige und die Texte für Newsletter und Info-Mail werden unter `/admin/settings/newsletters` gepflegt. Unterstützte Variablen sind `{vorname}`, `{nachname}`, `{firma}`, `{email}`, `{jahr}` und `{absender}`. Der Versand einer Firmenvorstellung wird über den vorbereiteten Einstieg „Firmenvorstellung senden“ im Newsletter-Modul als Info-Mail mit Anhang ausgeführt.

Argument:

```text
--key=<System-Cron-Schlüssel>
```

Der häufige Aufruf der Monatsprüfung ist beabsichtigt: Die Fachlogik entscheidet, ob im aktuellen Monat tatsächlich ein Lauf nötig ist. Nach Rotation des Schlüssels müssen alle Aufgaben sofort aktualisiert werden.

## OneDrive-Backup

`tools/backup-to-onedrive.sh` erzeugt je Lauf:

- `JJJJMM_TTHHMMSS_backup-files.zip`
- `JJJJMM_TTHHMMSS_backup-database.zip`
- `JJJJMM_TTHHMMSS_backup-sha.txt`
- `JJJJMM_TTHHMMSS_backup-report.txt`

Das Dateiarchiv enthält Projekt, `.env`, `vendor`, `storage` und versteckte Betriebsdateien, aber nicht `.git`. Es enthält damit hochsensible Zugangsdaten. Der Datenbankdump enthält Trigger, Routinen und Events.

Voraussetzungen:

- `bash`, `mariadb-dump`/`mysqldump`, `zip`, `unzip`, SHA-256-Werkzeug
- `rclone` und OneDrive-Remote
- `.backup.env` Modus 600
- `rclone.conf` möglichst außerhalb von `httpdocs`, Modus 600
- Arbeits- und lokales Backupverzeichnis außerhalb des Projekts

Einrichtung:

```bash
cp tools/backup-to-onedrive.env.example .backup.env
chmod 600 .backup.env
chmod 700 tools/backup-to-onedrive.sh
rclone config
rclone lsd onedrive:
tools/backup-to-onedrive.sh --local-only
tools/backup-to-onedrive.sh
```

Auf Plesk ohne Root kann `tools/install-rclone-private.sh` nach `../private/bin/rclone` installieren. Die offizielle Prüfsumme wird dabei geprüft.

Der Berichts-Endpunkt muss per HTTPS in `.backup.env` gesetzt sein:

```dotenv
BACKUP_REPORT_URL=https://<weconnect-domain>/cron/backup-report
```

Die Authentisierung wird aus `APP_KEY` abgeleitet und im Header übertragen; `APP_KEY` selbst verlässt den Server nicht.

Beispiel für einen täglichen Backup-Cron um 23:00 Uhr:

```cron
0 23 * * * /ABSOLUTER/PFAD/weconnect/tools/backup-to-onedrive.sh >> /ABSOLUTER/PFAD/weconnect-backup.log 2>&1
```

Der Cron muss unter demselben Betriebssystembenutzer laufen, der `rclone.conf`, `.backup.env`, Projektdateien und Datenbankzugang lesen darf. Die Logdatei muss außerhalb des Webroots liegen und in die Speicherüberwachung einbezogen werden.

Standardaufbewahrung:

- täglich 14 Tage
- wöchentlich 56 Tage
- monatlich 370 Tage
- jährlich 3650 Tage

## Wiederherstellung

1. Gewünschte Vierergruppe vollständig aus OneDrive herunterladen.
2. Prüfsummen prüfen.
3. In ein leeres Ziel entpacken.
4. Datenbank importieren.
5. Dateirechte, Webroot und PHP-Version herstellen.
6. Unveränderten `APP_KEY` und gegebenenfalls weitere Schlüssel aus der gesicherten `.env` verwenden.
7. Migrationstatus prüfen, aber keine Baseline blind ausführen.
8. Mail, Microsoft, Cronjobs und öffentliche Links testen.

```bash
sha256sum -c JJJJMM_TTHHMMSS_backup-sha.txt
unzip JJJJMM_TTHHMMSS_backup-files.zip -d /restore
unzip JJJJMM_TTHHMMSS_backup-database.zip -d /restore/database
mysql --host=DB_HOST --user=DB_USERNAME --password DB_DATABASE < /restore/database/JJJJMM_TTHHMMSS_backup-database.sql
```

Bei macOS `shasum -a 256 -c` statt `sha256sum -c` verwenden. Importbefehl an Hostrichtlinien anpassen und Passwort nicht in Shell-Historie schreiben.

## Log- und Speicherorte

- Webserver-/PHP-FPM-Fehlerlog: hostabhängig, in Plesk meist Domain-Protokolle
- Anwendung: viele technische Fehler über PHP `error_log()`
- Audit: `audit_logs`
- allgemeine Datenänderungen: `change_logs`
- Mailprotokolle: `offer_mail_log`, `lead_mail_log`, `tender_mail_log`
- Cron-/Importstatus: jeweilige Run-/Status-Tabellen und Adminseiten
- Dokumente und Archive: `storage/`
- Importarchive/Fehler: `import/.../archive` und `import/.../error`

Keine Logs mit Tokens oder Secrets an Tickets anhängen. Vor Weitergabe personenbezogene und geschäftliche Daten minimieren.
