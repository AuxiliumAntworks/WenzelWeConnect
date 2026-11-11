<?php
declare(strict_types=1);
/*
 * „je <Lademittel>“ im Angebots-PDF (Nutzerentscheidung 10.11.2026, alle PDF-Vorlagen): 84 % der Zeilenschrift (8,4 pt bei 10 pt), nicht fett, grau, ohne
 * Umbruch, auch wenn die Lademittel-Legende sonst Umbrüche in der ersten Spalte erlaubt. Echter mPDF-Ablauf mit
 * synthetischer Matrix (6 und 9 Zonen); Prüfung über Wortpositionen (pdftotext -bbox). Zusätzlich PLZ-Kopfzelle „PLZ“.
 *
 * Aufruf: php tests/offer_freight_per_unit_pdf_test.php [nachweis-ordner]  (legt PDF/PNG ab, wenn angegeben)
 */
require __DIR__.'/support/offer_freight_pdf_bootstrap.php';
require_once dirname(__DIR__).'/vendor/autoload.php';

$evidence = $argv[1] ?? '';
$out = sys_get_temp_dir().'/wc-per-unit-pdf-'.bin2hex(random_bytes(4));
mkdir($out, 0700, true);
$words = static function (string $file): array {
    exec('pdftotext -bbox '.escapeshellarg($file).' -', $lines, $status);
    contactRoleAssert($status === 0, 'PDF-Geometrie nicht lesbar');
    $xml = new DOMDocument(); $xml->loadXML(implode("\n", $lines));
    $list = [];
    foreach ($xml->getElementsByTagName('word') as $w) {
        $list[] = ['t'=>$w->textContent, 'x'=>(float)$w->getAttribute('xMin'), 'r'=>(float)$w->getAttribute('xMax'), 'y'=>(float)$w->getAttribute('yMin'), 'b'=>(float)$w->getAttribute('yMax')];
    }
    return $list;
};
$labels = ['1 Pal.','2 Pal.','3 Pal.','4 Pal.','5 Pal.','6 Pal.','7 Pal.','8 Pal.','9 Pal.','10 Pal.','ab 11 Pal. je Pal.','ab 17 Pal. je Pal.'];
foreach ([6, 9] as $zoneCount) {
    $rows = freightPdfGrid($zoneCount, count($labels));
    foreach ($rows as &$row) {
        $i = (int)$row['row_sort_order'] - 1;
        $row['customer_matrix_row_label'] = $labels[$i];
        $row['net_price'] = $i < 10 ? 20.21 + $i * 11.3 : 10.5 - ($i - 10) * 0.79;
    }
    unset($row);
    $prepared = App\Services\OfferFreightPdfDataService::prepare($rows, 120);
    foreach ($prepared['groups'] as &$group) {
        foreach ($group['zones'] as &$zone) { $zone['plz'] = '80-85'; }
        unset($zone);
        $group['loading_unit_legend'] = ['Pal. = Palette']; // Legende aktiv: erste Spalte darf sonst umbrechen
    }
    unset($group);
    $html = App\Views\OfferFreightPdfRenderer::html($prepared);
    contactRoleAssert(str_contains($html, '>PLZ</th>') && !str_contains($html, 'PLZs'), 'PLZ-Kopfzelle nicht „PLZ“');
    contactRoleAssert(substr_count($html, 'font-size:0.84em;font-weight:normal;color:#555;">je&nbsp;Pal.</span>') === 2, 'Zusatz nicht klein/normal/grau ausgegeben');
    contactRoleAssert(!str_contains($html, '<strong>ab 11 Pal. je Pal.</strong>'), 'Zusatz noch fett in der Bezeichnung');
    $mpdf = new Mpdf\Mpdf(['tempDir'=>$out.'/mpdf','margin_left'=>15,'margin_right'=>15,'margin_top'=>20,'margin_bottom'=>20,'default_font'=>'dejavusans','default_font_size'=>10]);
    $mpdf->WriteHTML('<style>'.App\Views\OfferPdfDocumentRenderer::styles(['font_family'=>'dejavusans','font_size_base'=>10,'font_size_heading'=>16]).'</style>'.$html);
    $file = $out.'/je-lademittel-'.$zoneCount.'.pdf';
    $mpdf->Output($file, 'F');
    $list = $words($file);
    $checked = 0;
    foreach ($list as $i => $w) {
        if ($w['t'] !== 'ab' || ($list[$i + 1]['t'] ?? '') !== '11' && ($list[$i + 1]['t'] ?? '') !== '17') { continue; }
        [$ab, $qty, $unit, $je, $unit2] = array_slice($list, $i, 5);
        contactRoleAssert([$unit['t'], $je['t'], $unit2['t']] === ['Pal.', 'je', 'Pal.'], 'Wortfolge unerwartet: '.json_encode(array_column(array_slice($list, $i, 5), 't')));
        // Kein Umbruch: alle Wörter auf derselben Zeile (Unterkante innerhalb 1 pt).
        foreach ([$qty, $unit, $je, $unit2] as $part) { contactRoleAssert(abs($part['b'] - $ab['b']) < 1.0, $zoneCount.' Zonen: „je Pal.“ umgebrochen'); }
        // Kleiner: Wortkasten von „je“ niedriger als bei „ab“ (8,4 pt statt Matrixschrift).
        contactRoleAssert(($je['b'] - $je['y']) < ($ab['b'] - $ab['y']) - 0.5, $zoneCount.' Zonen: „je Pal.“ nicht kleiner');
        // Keine Überlappung mit dem ersten Preis der Zeile.
        $price = null;
        foreach (array_slice($list, $i + 5) as $next) { if (abs($next['b'] - $ab['b']) < 1.0) { $price = $next; break; } }
        contactRoleAssert($price !== null && $unit2['r'] < $price['x'] - 1.0, $zoneCount.' Zonen: Zusatz überlappt Preis ('.json_encode([$unit2, $price]).')');
        $checked++;
    }
    contactRoleAssert($checked === 2, $zoneCount.' Zonen: nicht beide „ab“-Zeilen geprüft ('.$checked.')');
    if ($evidence !== '') {
        if (!is_dir($evidence)) { mkdir($evidence, 0700, true); }
        copy($file, $evidence.'/je-lademittel-'.$zoneCount.'.pdf');
        exec('pdftoppm -png -r 110 -f 1 -l 1 '.escapeshellarg($file).' '.escapeshellarg($evidence.'/je-lademittel-'.$zoneCount));
    }
}
array_map('unlink', glob($out.'/*.pdf') ?: []);
echo "Je-Lademittel-PDF (mPDF, 6 und 9 Zonen, Legende aktiv): Zusatz 84 % normal grau, ohne Umbruch, ohne Überlappung; Kopfzelle „PLZ“\n";
