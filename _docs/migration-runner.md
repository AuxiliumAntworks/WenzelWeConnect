# Migration-Runner

Schemaänderungen werden als nummerierte SQL-Dateien unter `_database/migrations/`
abgelegt und ausschließlich per CLI ausgeführt.

Seit 09.11.2026 gilt das für jede Datenbankänderung, also auch für einmalige
Datenänderungen wie Backfills, Startwerte, Bereinigungen und Korrekturen. Ad-hoc-SQL
und neue Laufzeit-DDL sind nicht zulässig (Regel in `AGENTS.md`, „Globale
Datenbankänderungen nur als Migration“).

## Bestehende Installation übernehmen

Vor der ersten Verwendung wird eine Kopie der Produktionsdatenbank erstellt und
gegen den aktuellen Anwendungsstand geprüft. Wenn alle bisherigen Migrationen
bereits manuell oder durch den früheren Runtime-Code enthalten sind:

```bash
php tools/migrate.php status
php tools/migrate.php baseline --yes
php tools/migrate.php status --check
```

`baseline` führt die SQL-Migrationsdateien nicht aus. Es schreibt aber in das Migrationsprotokoll, erzeugt `schema_migrations` und erfasst jede
vorhandene Datei mit SHA-256-Checksumme, Batch `0` und Zeitstempel. Am 17.09.2026 liegen 342 SQL-Dateien vor. Der Umfang richtet sich immer nach dem aktuellen Verzeichnisbestand.

## Regulärer Betrieb

```bash
php tools/migrate.php status
php tools/migrate.php migrate --dry-run
php tools/migrate.php migrate
php tools/migrate.php status --check
```

Der Runner sortiert nach dem vollständigen Dateinamen, verwendet einen
MySQL-Advisory-Lock gegen parallele Läufe, protokolliert nur vollständig
erfolgreiche Dateien und bricht beim ersten Fehler ab. Wegen der impliziten
Commits vieler MySQL-DDL-Anweisungen kann eine fehlgeschlagene Migration bereits
Teile des Schemas geändert haben. Sie muss fachlich korrigiert werden; sie wird
nicht automatisch als ausgeführt markiert.

Ausgeführte Dateien dürfen weder umbenannt noch verändert werden. Eine
Checksum-Abweichung oder eine fehlende bereits protokollierte Datei stoppt den
Runner. Neue Migrationen erhalten einen eindeutigen Dateinamen und dürfen keine
Schemaänderungen im HTTP-Request-Pfad voraussetzen.

## Bestehender Produktivbestand am 17.09.2026

Der lesende Live-Abgleich hat nur vier protokollierte Migrationen festgestellt. Eine pauschale Baseline ist deshalb noch nicht begründet. Siehe [Schema-Baseline und Migrationsabgleich](mandantenfaehigkeit/schema-baseline-und-migrationsabgleich.md) für die Prüfliste aller Dateien und konkrete Schemaabweichungen.

Auch `status` ist nicht garantiert rein lesend: `applied()` ruft `ensureTable()` auf. Für die Bestandsaufnahme das lokale Werkzeug `tools/migration-inventory.php` mit gesichertem Metadatenbeleg verwenden. Dieses führt kein SQL aus und bestätigt niemals automatisch die vollständige Wirkung einer Migration.

## Korrektur 06.10.2026: Migrationen 383–385

Die Postfachfreigaben, Newsletter-Schemavorbereitung und SMS-Tabellen liegen als fortlaufende Migrationen 383, 384 und 385 im regulären Verzeichnis. Die früher separat bereitgestellten `schema.sql` sind keine zweite Schemaquelle mehr. Migration 384 umfasst auch die bisherigen Spalten-/Indexänderungen des Newsletter-Installers; Bestandsbindung und Aktivierung bleiben ausdrücklich getrennt. Bereits angelegte Tabellen und befüllte Datensätze bleiben bei Wiederholung erhalten. Frühere Installer-Aufrufe erzeugten keine Runner-Einträge; der reguläre Runner führt die wiederholbaren Dateien aus und protokolliert sie. Bestehende Einträge und Dateien bis 382 nicht verändern oder pauschal neu baselinen.
