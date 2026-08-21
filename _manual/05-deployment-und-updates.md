# Deployment, Migrationen und Tests

## Grundregel

Deployment besteht aus Code, Composer-Abhängigkeiten, Datenbankmigrationen, beschreibbaren Dateien und Konfiguration. Nur Dateien zu kopieren ist kein vollständiges Update.

## Empfohlener Ablauf

1. Releaseumfang und dieses Handbuch prüfen.
2. Erfolgreiches Backup erstellen und Wiederherstellungsweg kennen.
3. Wartungsfenster festlegen, wenn DDL oder große Datenmigrationen anstehen.
4. Code atomar oder über ein versioniertes Releaseverzeichnis deployen; `.env`, `.backup.env`, `storage/`, Importarchive und `rclone.conf` erhalten.
5. Composer anhand des Lockfiles installieren:

   ```bash
   composer install --no-dev --prefer-dist --optimize-autoloader
   ```

6. Migrationstatus und Dry Run:

   ```bash
   php tools/migrate.php status
   php tools/migrate.php migrate --dry-run
   php tools/migrate.php migrate
   php tools/migrate.php status --check
   ```

7. Syntax-/Regressionstests ausführen.
8. PHP-FPM/OPcache kontrolliert neu laden, wenn das Hosting alte Dateien cached.
9. Smoke-Tests durchführen.
10. Cronjobs, Mail, Microsoft-Verbindungen, öffentliche Links und Backupbericht beobachten.
11. Nach Migration `276_newsletter_system.sql` den minütlichen Newsletter-Queue-Cron einrichten und Stundenlimit unter `/admin/settings/newsletters` prüfen.

## Migrationen

SQL-Dateien unter `_database/migrations/` werden lexikografisch nach vollständigem Dateinamen ausgeführt. Bereits angewendete Dateien niemals ändern, löschen oder umbenennen. Für jede Änderung eine neue, eindeutig benannte Migration erstellen.

Der Runner:

- verwendet `schema_migrations` mit SHA-256-Checksummen
- sperrt parallele Läufe per MySQL Advisory Lock
- bricht beim ersten Fehler ab
- markiert nur vollständig erfolgreiche Dateien

MySQL-/MariaDB-DDL erzeugt oft implizite Commits. Nach einem Fehler kann ein Teil der Datei bereits angewendet sein. Nicht blind erneut starten: Schema prüfen, Ursache verstehen und fachlich sichere Reparaturmigration erstellen.

`baseline --yes` ist nur für die einmalige Übernahme einer nachweislich vollständig migrierten Altinstallation gedacht. Es führt kein SQL aus und darf nicht verwendet werden, um unbekannte Lücken zu überspringen.

Die aktuellen Mehrfirmenänderungen liegen in:

- `273_offer_companies.sql`
- `274_customer_document_companies.sql`

## Tests

Schnelle Grundprüfungen:

```bash
composer check
php -l public/index.php
php tests/system_compatibility_check_test.php
php tests/migration_runner_test.php
php tests/customer_document_tool_test.php
php tests/offer_companies_test.php
```

Weitere betroffene PHP-Tests direkt mit `php tests/<datei>.php` ausführen. Viele Tests prüfen Strukturinvarianten ohne separate Testdatenbank. Für Browserabläufe stehen Playwright-Tests zur Verfügung:

```bash
npm ci
npx playwright test
```

Node/Playwright ist Entwicklungs-/Abnahmeinfrastruktur, keine Produktionsabhängigkeit.

## Smoke-Test nach Deployment

- Login lokal und optional mit Microsoft
- Dashboard und Kundenliste
- Lead öffnen, Verantwortlichenfilter, Kalenderstatus
- Angebot öffnen/erstellen, PDF erzeugen, Testversand
- Firma und Briefpapier eines Angebots prüfen; Intermodal-Mischung muss blockiert werden
- Ausschreibungsliste und Kundenbezug
- Systembrief mit korrektem Absendeunternehmen als PDF erzeugen
- Dokument-/Angebotslisten nach Unternehmen filtern
- Upload und geschützter Download
- Umsatz-/Importstatus ohne Importzwang öffnen
- `/admin/system/compatibility`
- Cronstatus und Testmail

## Rollback

Code-Rollback und Datenbank-Rollback sind getrennt. SQL-Migrationen besitzen nicht automatisch Down-Migrationen. Vor einem Release mit Schemaänderung:

- vollständiges Backup sicherstellen
- Vorwärtskompatibilität des alten Codes prüfen
- bei destruktiven Änderungen expliziten Rückweg planen
- keine Rücksetzung mit `git reset --hard` auf produktiven, ungesicherten Dateien

Bei fehlgeschlagenem Deployment zuerst Schreibverkehr begrenzen, Fehler dokumentieren und entscheiden, ob Vorwärtsreparatur oder vollständige Wiederherstellung sicherer ist.

## Dokumentationspflicht bei Änderungen

Jeder betriebsrelevante Change aktualisiert im selben Commit/Arbeitspaket:

- betroffenes Kapitel in `_manual/`
- `_manual/CHANGELOG.md`
- bei neuen externen URLs zusätzlich `_docs/externe-quellen.md`
- bei Sicherheitsauswirkungen zusätzlich `_docs/security-risiken.md`
- bei neuen Cronjobs die Tabelle in `04-betrieb-und-backup.md`
- bei neuen `.env`-Schlüsseln `_manual/env.example`
