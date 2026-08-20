# WeConnect-Backup nach Microsoft OneDrive

Das Backup erzeugt pro Lauf zwei ZIP-Dateien mit demselben Präfix `JJJJMM_TTHHMMSS`:

- `JJJJMM_TTHHMMSS_backup-files.zip`: das vollständige betriebsnotwendige Projektverzeichnis einschließlich `.env`, `vendor`, `storage` und versteckter Dateien; `.git` wird bewusst ausgeschlossen
- `JJJJMM_TTHHMMSS_backup-database.zip`: einen konsistenten MariaDB/MySQL-Dump einschließlich Triggern, Routinen und Events

Zusätzlich werden `JJJJMM_TTHHMMSS_backup-sha.txt` und `JJJJMM_TTHHMMSS_backup-report.txt` abgelegt. Der Präfix wird einmal beim Start erzeugt und für alle vier Dateien unverändert verwendet. Das Arbeits- und das lokale Backup-Verzeichnis müssen außerhalb des Projektverzeichnisses liegen, damit alte Backups nicht erneut mitgesichert werden.

In OneDrive werden die Dateien nach Kategorie, Jahr und Monat abgelegt, zum Beispiel `WeConnect-Backup/daily/2026/08/`. Weitere Unterordner für Tag oder Laufzeit werden nicht erzeugt. Jeder weitere Lauf erhält einen neuen Präfix; dadurch bleiben auch mehrere vollständige Vierergruppen desselben Tages erhalten.

Nach jedem tatsächlichen Backup-Lauf sendet WeConnect einen Statusbericht an `weconnect@wenzel-logistics.com`. Gemeldet werden erfolgreiche und fehlgeschlagene Läufe. `--check` versendet keine Nachricht. Der Aufruf erfolgt über `BACKUP_REPORT_URL` und nutzt den bereits konfigurierten Mailtransport der Anwendung. Der Reporting-Endpunkt ist per HTTPS und einem automatisch aus dem vorhandenen `APP_KEY` abgeleiteten, eigenständigen Token im `X-Cron-Key`-Header geschützt; der `APP_KEY` selbst wird nicht übertragen.

Die Git-Historie ist für den Betrieb nicht erforderlich und wird separat durch das konfigurierte Git-Remote gesichert. Im aktuellen Projekt spart ihr Ausschluss rund 349 MB unkomprimierte Daten pro Sicherung.

## Voraussetzungen

- Bash, `mariadb-dump` oder `mysqldump`, `zip`, `unzip` und `sha256sum` oder `shasum`
- `rclone` mit einem eingerichteten OneDrive-Remote

OneDrive einmalig unter demselben Benutzer einrichten, der später den Cronjob ausführt:

```bash
rclone config
rclone lsd onedrive:
```

Das Remote kann frei benannt werden. Der Name muss anschließend bei `RCLONE_REMOTE` eingetragen werden.

Auf einem Plesk-Host ohne Root-Rechte kann die fest versionierte rclone-Binärdatei in das private Verzeichnis installiert werden:

```bash
/bin/bash tools/install-rclone-private.sh
```

Der Installer erkennt `amd64`, `arm64` und `386`, lädt ausschließlich von `downloads.rclone.org`, prüft die offizielle SHA-256-Summe und installiert mit Berechtigung 700 nach `../private/bin/rclone`. Anschließend wird die OneDrive-Konfiguration mit einem expliziten privaten Pfad angelegt:

```bash
../private/bin/rclone --config ../private/rclone.conf config
```

Auf einem Host ohne Browser bei der Browserfrage `n` wählen und die angezeigte `rclone authorize "onedrive"`-Anweisung auf einem Rechner mit Browser ausführen. Danach das ausgegebene Token in die wartende Host-Konfiguration einfügen.

## Installation

```bash
cp tools/backup-to-onedrive.env.example .backup.env
chmod 600 .backup.env
chmod 700 tools/backup-to-onedrive.sh
editor .backup.env
```

Für das E-Mail-Reporting muss der öffentliche HTTPS-Endpunkt eingetragen sein:

```dotenv
BACKUP_REPORT_URL=https://weconnect.wenzel-logistics.com/cron/backup-report
```

`.backup.env` liegt damit im Projekt, wird aber durch `.gitignore` nicht eingecheckt. Die ZIP-Dateien werden bewusst ohne zusätzliches Archivkennwort erzeugt. Dadurch bleiben Erstellung, Prüfung und Wiederherstellung auch im eingeschränkten Plesk-Chroot zuverlässig.

Die Host-Voraussetzungen werden innerhalb von WeConnect geprüft. Als Superadmin aufrufen:

```text
/admin/system/compatibility
```

Die bestehende, ausschließlich für Superadmins verfügbare Kompatibilitätsprüfung enthält eine eigene Kategorie `Backup`. Sie prüft PHP- und Hostfunktionen, externe Programme, Konfiguration, Pfade, Schreibrechte und freien Speicher. Zugangsdaten und Kennwörter werden nicht ausgegeben. Es gibt keinen öffentlichen Diagnose-Endpunkt.

Ersten Lauf zunächst nur lokal durchführen:

```bash
tools/backup-to-onedrive.sh --local-only
```

Danach den OneDrive-Lauf starten:

```bash
tools/backup-to-onedrive.sh
```

## Zeitplan und Aufbewahrung

Beispiel für einen täglichen Lauf um 23:00 Uhr über die persönliche Crontab (`crontab -e`):

```cron
0 23 * * * /ABSOLUTER/PFAD/weconnect/tools/backup-to-onedrive.sh >> /ABSOLUTER/PFAD/weconnect-backup.log 2>&1
```

Jeder Lauf wird als tägliche Sicherung gespeichert. Sonntags entsteht zusätzlich eine wöchentliche, am ersten Tag eines Monats eine monatliche und am 1. Januar eine jährliche Kopie. Standardmäßig bleiben tägliche Sicherungen 14 Tage, wöchentliche 56 Tage, monatliche 370 Tage und jährliche 3.650 Tage erhalten. Jahresbackups liegen unter `yearly/YYYY/01/`. Weil die Sicherungen eigenständige ZIP-Dateien sind, benötigen die zusätzlichen Kopien entsprechend OneDrive-Speicherplatz.

## Wiederherstellung

1. Den gewünschten Ordner vollständig aus OneDrive herunterladen.
2. Im Ordner `sha256sum -c JJJJMM_TTHHMMSS_backup-sha.txt` (Linux) beziehungsweise `shasum -a 256 -c JJJJMM_TTHHMMSS_backup-sha.txt` (macOS) ausführen.
3. Das Dateiarchiv in ein leeres Zielverzeichnis entpacken.
4. Das Datenbankarchiv entpacken und den SQL-Dump importieren.

```bash
unzip JJJJMM_TTHHMMSS_backup-files.zip -d /restore
unzip JJJJMM_TTHHMMSS_backup-database.zip -d /restore/database
mysql --host=DB_HOST --user=DB_USERNAME --password < /restore/database/JJJJMM_TTHHMMSS_backup-database.sql
```

Eine Rücksicherung sollte mindestens quartalsweise in einer isolierten Testumgebung geprüft werden.

## Sicherheitshinweise

- Das Dateiarchiv enthält die `.env` und damit Zugangsdaten. Der Schutz erfolgt durch die Zugriffsrechte des Host-Kontos, die verschlüsselte Übertragung und die Zugriffskontrollen von Microsoft 365/OneDrive.
- Zugriffe auf Host und OneDrive sollten mit MFA, restriktiven Berechtigungen und regelmäßiger Kontrolle der Anmelde- und Freigabeaktivitäten abgesichert werden.
- Ein Datenbank-Dump mit `--single-transaction` ist für transaktionale Tabellen konsistent. Nicht-transaktionale Tabellen sollten während des Dumps nicht verändert werden.
- Temporäre Dumps werden mit Dateimodus 600 erzeugt und nach dem Archivieren auch bei einem Fehler entfernt.
