<?php
declare(strict_types=1);

/*
 * Nutzerauftrag 09.11.2026 (Konzept _docs/frachtmatrix-import-vereinheitlichung-konzept.md, Schritt 1):
 * Referenzergebnisse des bestehenden Matriximports für alle Beispieltabellen festhalten.
 * Jede Beispieldatei wird mit jeder Preisbasis (ohne Auswahl, FP, VP, PP, GW) durch
 * FreightMatrixImportSelection::validate() geführt. Festgehalten werden nur die
 * speicherrelevanten Felder. Abweichungen zeigen eine Verhaltensänderung des Bestandsimports.
 *
 * Aufruf:  php tests/freight_matrix_import_reference_test.php          (vergleichen)
 *          php tests/freight_matrix_import_reference_test.php --write  (Referenz neu schreiben, nur bewusst)
 */

require dirname(__DIR__).'/app/bootstrap.php';
require __DIR__.'/support/freight_matrix_import_reference.php';

$file = __DIR__.'/fixtures/freight_matrix_import_reference.json';
$actual = freight_matrix_import_reference_collect(__DIR__.'/fixtures');

if (in_array('--write', $argv, true)) {
    file_put_contents($file, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)."\n");
    echo 'Referenz geschrieben: '.count($actual)." Fälle\n";
    exit(0);
}

$expected = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
foreach ($expected as $case => $result) {
    if (!array_key_exists($case, $actual)) { $failures[] = $case.': fehlt'; continue; }
    if ($actual[$case] !== $result) { $failures[] = $case.': abweichend'; }
}
foreach (array_diff(array_keys($actual), array_keys($expected)) as $case) { $failures[] = $case.': neu, nicht in der Referenz'; }

$okCases = count(array_filter($expected, static fn(array $r): bool => $r['ok']));
if ($failures) {
    fwrite(STDERR, "FEHLER\n".implode("\n", $failures)."\n");
    exit(1);
}
echo 'OK: '.count($expected).' Fälle, davon '.$okCases." importfähig\n";
