<?php
declare(strict_types=1);

/*
 * Teil von tests/freight_matrix_xlsx_reader_browser_test.cjs (Nutzerauftrag 10.11.2026):
 * Der aus der .xlsx eingelesene Tabellentext muss im bestehenden Import („Matrix importieren“)
 * für jede Preisbasis dasselbe speicherrelevante Ergebnis liefern wie der eingefügte Originaltext
 * (tests/fixtures/freight_matrix_import_reference.json).
 */

use App\Services\FreightMatrixImportSelection;

require dirname(__DIR__, 2).'/app/bootstrap.php';
require __DIR__.'/freight_matrix_import_reference.php';

$dir = $argv[1] ?? '';
if ($dir === '' || !is_dir($dir)) { fwrite(STDERR, "Ordner mit eingelesenen Tabellen fehlt\n"); exit(2); }
$reference = json_decode((string)file_get_contents(dirname(__DIR__).'/fixtures/freight_matrix_import_reference.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
$cases = 0;
$importable = 0;
foreach (glob($dir.'/freight_matrix_*') ?: [] as $file) {
    $name = basename($file);
    $text = (string)file_get_contents($file);
    foreach ([null, 'FP', 'VP', 'PP', 'GW'] as $basis) {
        $key = $name.'|'.($basis ?? 'ohne');
        if (!array_key_exists($key, $reference)) { $failures[] = $key.': keine Referenz'; continue; }
        try { $actual = freight_matrix_import_reference_project(FreightMatrixImportSelection::validate($text, $basis)); }
        catch (Throwable $e) { $actual = ['ok' => false, 'exception' => $e->getMessage()]; }
        $cases++;
        if (!empty($reference[$key]['ok'])) { $importable++; }
        $expected = $reference[$key];
        if (str_ends_with($name, '.md')) {
            // Markdown-Quelle: Die Trennzeile „| --- |“ gibt es in Excel nicht. Fehlertexte mit Zeilennummern
            // daher gegen die Tabelle ohne Trennzeile vergleichen; alle übrigen Felder gegen die Referenz.
            $rows = [];
            foreach (preg_split('/\R/u', (string)file_get_contents(dirname(__DIR__).'/fixtures/'.$name)) ?: [] as $line) {
                $line = trim($line);
                if (!str_starts_with($line, '|') || preg_match('/^\|(\s*:?-{3,}:?\s*\|)+$/', $line)) { continue; }
                $rows[] = implode("\t", array_map('trim', explode('|', trim($line, '|'))));
            }
            try { $expected['errors'] = freight_matrix_import_reference_project(FreightMatrixImportSelection::validate(implode("\n", $rows), $basis))['errors']; }
            catch (Throwable) {}
        }
        if ($actual !== $expected) {
            $detail = '';
            foreach (['ok', 'errors', 'schema', 'rows', 'metadata', 'zone_numbers', 'exception'] as $field) {
                if (($actual[$field] ?? null) !== ($expected[$field] ?? null)) { $detail .= ' '.$field; }
            }
            $failures[] = $key.': abweichend in'.$detail;
        }
    }
}
if ($failures) { fwrite(STDERR, implode("\n", $failures)."\n"); exit(1); }
echo "Parser: {$cases} Fälle wie Referenz, davon {$importable} importfähig\n";
