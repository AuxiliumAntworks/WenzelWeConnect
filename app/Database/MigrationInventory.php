<?php
declare(strict_types=1);

namespace App\Database;

use InvalidArgumentException;
use RuntimeException;

/** Offline evidence inventory, deliberately NOT a migration completion detector. */
final class MigrationInventory
{
    public static function build(string $directory, array $snapshot): array
    {
        foreach (['table', 'column', 'index', 'foreign_key', 'migration'] as $kind) {
            if (!isset($snapshot[$kind]) || !is_array($snapshot[$kind])) {
                throw new InvalidArgumentException('Unvollständiger Metadatenbeleg: '.$kind);
            }
        }
        $tables = [];
        foreach ($snapshot['table'] as $row) {
            if (!is_string($row['table'] ?? null) || isset($tables[$row['table']])) {
                throw new InvalidArgumentException('Ungültiger oder doppelter Tabellenname.');
            }
            $tables[$row['table']] = true;
        }
        $columns = [];
        foreach ($snapshot['column'] as $row) {
            if (!isset($tables[$row['table'] ?? '']) || !is_string($row['column'] ?? null)) {
                throw new InvalidArgumentException('Ungültiger Spaltenbeleg.');
            }
            $columns[$row['table']][$row['column']] = true;
        }
        $recorded = [];
        foreach ($snapshot['migration'] as $row) {
            $name = $row['migration'] ?? null;
            $hash = $row['checksum'] ?? null;
            if (!is_string($name) || !is_string($hash) || !preg_match('/^[a-f0-9]{64}$/', $hash) || isset($recorded[$name])) {
                throw new InvalidArgumentException('Ungültiger oder doppelter Migrationsbeleg.');
            }
            $recorded[$name] = $hash;
        }
        if (!is_dir($directory)) { throw new InvalidArgumentException('Migrationsverzeichnis fehlt.'); }
        $paths = glob(rtrim($directory, '/').'/*.sql') ?: [];
        sort($paths, SORT_STRING);
        if ($paths === []) { throw new InvalidArgumentException('Keine SQL-Migrationen gefunden.'); }
        $result = [];
        foreach ($paths as $path) {
            $sql = file_get_contents($path);
            if ($sql === false) { throw new RuntimeException('Migrationsdatei nicht lesbar.'); }
            $name = basename($path);
            $checksum = hash('sha256', $sql);
            $status = !isset($recorded[$name]) ? 'not_recorded' : (hash_equals($recorded[$name], $checksum) ? 'recorded_checksum_matches' : 'checksum_mismatch');
            unset($recorded[$name]);
            $verbs = [];
            $observations = [];
            $manual = [];
            foreach (MigrationRunner::splitStatements($sql) as $statement) {
                $statement = self::withoutLeadingComments($statement);
                if (trim($statement, " \n\r\t;") === '') { continue; }
                preg_match('/^([A-Za-z]+)/', $statement, $match);
                $verb = strtoupper($match[1] ?? 'UNKNOWN');
                $verbs[$verb] = ($verbs[$verb] ?? 0) + 1;
                $id = '`?([a-zA-Z_][a-zA-Z0-9_]*)`?';
                if (preg_match('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?'.$id.'\s*\(/i', $statement, $m)) {
                    $observations[] = ['kind'=>'table', 'table'=>$m[1], 'name'=>$m[1], 'present'=>isset($tables[$m[1]])];
                    $manual['definition_and_constraints'] = true;
                } elseif (preg_match('/^ALTER\s+TABLE\s+'.$id.'\s+ADD\s+(?:COLUMN\s+)?(?:IF\s+NOT\s+EXISTS\s+)?'.$id.'\s+(?:BIGINT|INT|INTEGER|TINYINT|SMALLINT|MEDIUMINT|VARCHAR|CHAR|TEXT|LONGTEXT|MEDIUMTEXT|DATE|DATETIME|TIMESTAMP|DECIMAL|FLOAT|DOUBLE|JSON|ENUM|BOOLEAN|BOOL|BLOB|LONGBLOB|VARBINARY|BINARY)\b/i', $statement, $m)) {
                    $observations[] = ['kind'=>'column', 'table'=>$m[1], 'name'=>$m[2], 'present'=>isset($columns[$m[1]][$m[2]])];
                    $manual['definition_and_remaining_alter_clauses'] = true;
                } else {
                    $manual['statement_not_structurally_checked'] = true;
                }
                if (in_array($verb, ['INSERT','UPDATE','DELETE','REPLACE','TRUNCATE'], true)) { $manual['data_effect'] = true; }
                if (in_array($verb, ['SET','PREPARE','EXECUTE','DEALLOCATE','CALL','DO'], true)) { $manual['dynamic_or_session_sql'] = true; }
                if (in_array($verb, ['DROP','RENAME'], true)) { $manual['historical_or_destructive_effect'] = true; }
            }
            // Presence is merely a name observation. Later migrations can alter/drop objects.
            $result[] = ['migration'=>$name, 'sha256'=>$checksum, 'ledger_status'=>$status,
                'statements'=>$verbs, 'name_observations'=>$observations,
                'manual_checks'=>array_keys($manual), 'completion'=>'not_determined'];
        }
        return ['format_version'=>1, 'snapshot_captured_at'=>$snapshot['captured_at'] ?? null,
            'scope'=>'Offline ledger checksums and direct CREATE TABLE / first ADD COLUMN name observations only; no SQL execution, no completion inference.',
            'migration_count'=>count($result), 'recorded_files_missing_locally'=>array_keys($recorded), 'migrations'=>$result];
    }

    private static function withoutLeadingComments(string $sql): string
    {
        do {
            $old = $sql;
            $sql = ltrim($sql);
            // Executable MySQL comments must remain unclassified, never silently discarded.
            $sql = preg_replace('~^(?:--(?=\s|$)[^\n]*(?:\n|$)|\#[^\n]*(?:\n|$)|/\*(?![!+]|M!)[\s\S]*?\*/)~', '', $sql, 1) ?? $sql;
        } while ($sql !== $old);
        return $sql;
    }

    public static function markdown(array $report): string
    {
        $escape = static fn(string $value): string => str_replace(["\r", "\n", '|', '`'], [' ', ' ', '\\|', ''], $value);
        $out = "# Migrationsabgleich – Offline-Prüfliste\n\n";
        $out .= 'Metadatenstand: '.$escape((string)$report['snapshot_captured_at']).". Dateien: ".$report['migration_count'].".\n\n";
        $out .= "**Keine Ausführungs- oder Baseline-Freigabe.** Namensgleichheit beweist weder Definitionen noch Datenänderungen. Fehlende Namen können durch spätere Migrationen erklärt sein. Protokollierte Dateien sind nur über ihre Checksumme bestätigt. Alle Wirkungsprüfungen bleiben offen.\n\n";
        $out .= "Direkte CREATE TABLE und die erste einfache ADD-COLUMN-Klausel werden als Namensbeobachtung erfasst; weitere ALTER-Klauseln, dynamisches SQL, Defaults, Constraints und DML benötigen Prüfung.\n\n";
        if ($report['recorded_files_missing_locally'] !== []) {
            $out .= '**Protokolliert, aber lokal fehlend:** '.$escape(implode(', ', $report['recorded_files_missing_locally']))."\n\n";
        }
        $out .= "| Datei | Protokoll / SHA-256 | Anweisungen | Namen im Beleg | Offene Prüfarten |\n| --- | --- | --- | --- | --- |\n";
        foreach ($report['migrations'] as $row) {
            $labels = ['not_recorded'=>'Nicht protokolliert', 'recorded_checksum_matches'=>'Checksumme stimmt', 'checksum_mismatch'=>'CHECKSUMME ABWEICHEND'];
            $names = array_map(static fn(array $o): string => $o['table'].($o['kind']==='column' ? '.'.$o['name'] : '').': '.($o['present'] ? 'vorhanden' : 'nicht vorhanden'), $row['name_observations']);
            $verbs = [];
            foreach ($row['statements'] as $verb=>$count) { $verbs[] = $verb.' × '.$count; }
            $out .= '| '.$escape($row['migration']).' | '.$labels[$row['ledger_status']].' | '.$escape(implode(', ', $verbs)).' | '.$escape(implode('; ', $names) ?: 'Keine direkte Namensprüfung').' | '.$escape(implode(', ', $row['manual_checks']) ?: 'Wirkung bestätigen')." |\n";
        }
        return $out;
    }
}
