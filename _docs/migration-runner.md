# Migration-Runner

Schemaänderungen werden als nummerierte SQL-Dateien unter `_database/migrations/`
abgelegt und ausschließlich per CLI ausgeführt.

## Bestehende Installation übernehmen

Vor der ersten Verwendung wird eine Kopie der Produktionsdatenbank erstellt und
gegen den aktuellen Anwendungsstand geprüft. Wenn alle bisherigen Migrationen
bereits manuell oder durch den früheren Runtime-Code enthalten sind:

```bash
php tools/migrate.php status
php tools/migrate.php baseline --yes
php tools/migrate.php status --check
```

`baseline` führt kein SQL aus. Es erzeugt `schema_migrations` und erfasst jede
vorhandene Datei mit SHA-256-Checksumme, Batch `0` und Zeitstempel. Aktuell
werden 247 Dateien erfasst; der frühere Planungsstand nannte 239.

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
