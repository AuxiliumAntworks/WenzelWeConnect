<?php
declare(strict_types=1);

// Kundendokument-Brieftext: „|“-Zeilen werden im PDF zur Tabelle ohne Linien (Nutzerauftrag 26.11.2026, alle Mandanten).
// Abgedeckt: Jodit-Absätze mit Textausrichtung, Umschalt+Enter (<br>), führendes &nbsp;, gemischte Absätze,
// unveränderter Bestand ohne „|“ und bisheriges Ergebnis für schlichte <p>-Zeilen.

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Services\CustomerDocumentService as S;

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures++;
        fwrite(STDERR, "FAIL: {$message}\n");
    }
};
$render = static fn(string $html): string => S::pipeRowsToTables(S::sanitizeBodyHtml($html), 170.0);

$signatureTable = '<table class="pipe-table" style="width:170mm"><tr><td style="width:43mm">Werner Moritz</td><td style="width:127mm">Christian Praxmarer</td></tr>'
    . '<tr><td style="width:43mm">Wenzel Logistics GmbH</td><td style="width:127mm">AFS Logistic Solutions</td></tr></table>';

// 1. Bisheriges Verhalten für schlichte Absätze bleibt byte-gleich.
$assert(
    $render('<p>Werner Moritz | Christian Praxmarer</p><p>Wenzel Logistics GmbH | AFS Logistic Solutions</p>') === $signatureTable,
    'plain paragraphs keep previous table output'
);

// 2. Jodit-Stand aus dem Editor: Blocksatz, Umschalt+Enter, &nbsp; nach „|“.
$jodit = "<p style=\"text-align:justify\">Mit freundlichen Grüßen</p>\r\n\r\n"
    . "<p style=\"text-align:justify\">Werner Moritz |&nbsp;Christian Praxmarer<br>Wenzel Logistics GmbH |&nbsp;AFS Logistic Solutions</p>\r\n\r\n"
    . "<p style=\"text-align:justify\"><br></p>";
$out = $render($jodit);
$assert(str_contains($out, $signatureTable), 'aligned paragraph with <br> rows becomes one table without &nbsp;');
$assert(str_starts_with($out, '<p style="text-align:justify">Mit freundlichen Grüßen</p>'), 'preceding paragraph unchanged');
$assert(str_ends_with($out, '<p style="text-align:justify"><br></p>'), 'trailing empty paragraph unchanged');
$assert(!str_contains($out, '|'), 'no pipe printed');

// 3. Gemischter Absatz: Text davor/danach bleibt Absatz mit seiner Ausrichtung.
$out = $render('<p style="text-align:center">Mit freundlichen Grüßen<br>A | B<br>C | D<br>Anhang</p>');
$assert(
    preg_match('#^<p style="text-align:center">Mit freundlichen Grüßen</p><table class="pipe-table"[^>]*><tr><td[^>]*>A</td><td[^>]*>B</td></tr><tr><td[^>]*>C</td><td[^>]*>D</td></tr></table><p style="text-align:center">Anhang</p>$#u', $out) === 1,
    'mixed paragraph splits into paragraph, table, paragraph: ' . $out
);

// 4. Aufeinanderfolgende Absätze und <br>-Zeilen bilden eine gemeinsame Tabelle.
$out = $render('<p>A | B<br>C | D</p><p style="text-align:justify">E | F</p>');
$assert(substr_count($out, '<table') === 1 && substr_count($out, '<tr>') === 3, 'consecutive rows share one table');

// 5. Bestand ohne „|“ bleibt unverändert; Listen und Tabellen werden nicht berührt.
foreach ([
    '<p style="text-align:justify">Kein Trenner<br>zweite Zeile</p>',
    '<ul><li>A | B</li></ul>',
    '<table><tr><td>A | B</td></tr></table>',
    '<p><a href="https://example.test/?a=1|2">Link</a></p>',
] as $unchanged) {
    $sanitized = S::sanitizeBodyHtml($unchanged);
    $assert(S::pipeRowsToTables($sanitized, 170.0) === $sanitized, 'unchanged: ' . $unchanged);
}

// 6. Formatierung über <br> hinweg: kein Aufteilen mitten im Tag, bisheriges Verhalten (eine Zeile).
$out = $render('<p><strong>A | B<br>C | D</strong></p>');
$assert(substr_count($out, '<tr>') === 1 && str_contains($out, '<strong>A</td>'), 'unbalanced formatting keeps single-row fallback');

// 7. Formatierung innerhalb einer Zeile bleibt in der Zelle erhalten.
$out = $render('<p style="text-align:justify"><strong>Werner Moritz</strong> | Christian Praxmarer<br>Wenzel | AFS</p>');
$assert(str_contains($out, '<td style="width:') && str_contains($out, '><strong>Werner Moritz</strong></td>'), 'inline formatting kept per cell');

// 8. PDF-Pipeline: Seitenumbruch-Variable und Tabelle nebeneinander.
$body = S::applyTemplateVariables(S::sanitizeBodyHtml('<p style="text-align:justify">A | B</p><p>{document.page_break}</p><p>C | D</p>'), [], 'Wien');
$out = S::pipeRowsToTables($body, 170.0);
$assert(substr_count($out, '<table') === 2 && str_contains($out, '<pagebreak />'), 'page break separates two tables');

// 9. Breitenzeile in mm: eigene Zeile davor, nicht gedruckt, Tabelle so breit wie angegeben.
$out = $render('<p style="text-align:justify">[70mm|50mm]<br>Werner Moritz |&nbsp;Christian Praxmarer<br>Wenzel Logistics GmbH | AFS Logistic Solutions</p>');
$assert(
    $out === '<table class="pipe-table" style="width:120mm"><tr><td style="width:70mm">Werner Moritz</td><td style="width:50mm">Christian Praxmarer</td></tr>'
        . '<tr><td style="width:70mm">Wenzel Logistics GmbH</td><td style="width:50mm">AFS Logistic Solutions</td></tr></table>',
    'mm width line applied and not printed: ' . $out
);

// 10. Prozent von der Textbreite, eigene Absätze, Leerzeichen und Komma erlaubt.
$out = $render('<p>[ 40% | 60% ]</p><p>A | B</p>');
$assert(str_contains($out, 'style="width:170mm"') && str_contains($out, '<td style="width:68mm">A</td><td style="width:102mm">B</td>'), 'percent widths: ' . $out);
$out = $render('<p>[25,5mm|50%]</p><p>A | B</p>');
$assert(str_contains($out, '<td style="width:25.5mm">A</td><td style="width:85mm">B</td>'), 'mixed mm/% with comma: ' . $out);

// 11. Zu breit: proportional auf Textbreite verkleinert.
$out = $render('<p>[200mm|140mm]</p><p>A | B</p>');
$assert(str_contains($out, 'style="width:170mm"') && str_contains($out, '<td style="width:100mm">A</td><td style="width:70mm">B</td>'), 'oversized widths scaled: ' . $out);

// 12. Fehlende Werte teilen sich die Restbreite, überzählige entfallen.
$out = $render('<p>[50mm]</p><p>A | B | C</p>');
$assert(str_contains($out, '<td style="width:50mm">A</td><td style="width:60mm">B</td><td style="width:60mm">C</td>'), 'missing widths share rest: ' . $out);
$out = $render('<p>[30mm|30mm|30mm]</p><p>A | B</p>');
$assert(str_contains($out, 'style="width:60mm"') && substr_count($out, '<td') === 2, 'surplus widths ignored: ' . $out);

// 13. Breitenzeile ohne folgende „|“-Zeile bleibt sichtbarer Text; gilt nur für die direkt folgende Tabelle.
$out = $render('<p>[70mm|50mm]</p><p>Text</p>');
$assert($out === '<p>[70mm|50mm]</p><p>Text</p>', 'orphan width line kept as text: ' . $out);
$out = $render('<p>[70mm|50mm]</p><p>A | B</p><p>Zwischentext</p><p>Kundenbetreuung: | Werner Moritz</p>');
$assert(substr_count($out, '<table') === 2 && str_contains($out, '<td style="width:70mm">A</td>') && !str_contains($out, '<td style="width:70mm">Kundenbetreuung:'), 'width line only for next table');

// 14. Neue Breitenzeile beginnt eine neue Tabelle.
$out = $render('<p>A | B<br>[30mm|140mm]<br>C | D</p>');
$assert(substr_count($out, '<table') === 2 && str_contains($out, '<td style="width:30mm">C</td>'), 'width line starts new table: ' . $out);

if ($failures > 0) {
    fwrite(STDERR, "{$failures} Prüfung(en) fehlgeschlagen.\n");
    exit(1);
}
echo "customer_document_pipe_table_test: OK\n";
