<?php
declare(strict_types=1);
// Zwischenblatt (Nutzerauftrag 10.11.2026): Editortyp, Strukturbereich (immer Hauptpunkt), Nummerierung ohne
// Zählung, Position in der gemeinsamen Reihenfolge, Renderer, Vorlagenwert und echter Wenzel-mPDF-Weg.
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';

use App\Services\OfferBlockEditorRegistry as Registry;
use App\Services\OfferBlockNumberingService as Numbering;
use App\Services\OfferBlockOrderingService as Ordering;
use App\Services\OfferManualOrder;
use App\Services\OfferPdfInterleafLayout as InterleafLayout;
use App\Services\OfferStructureLayout;
use App\Views\OfferContentRenderer as Content;
use App\Views\OfferInterleafPdfRenderer as InterleafPdf;
use App\Views\OfferPdfDocumentRenderer as Renderer;

$assert = static function(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$rejects = static function(callable $call, string $message): void {
    try { $call(); } catch (InvalidArgumentException|DomainException) { return; }
    throw new RuntimeException($message);
};
$marker = Content::pageBreakHtml();

// 1. Editortyp und Typableitung.
$interleaf = static fn(array $overrides = []): array => pdfDocumentTestBlock('custom.interleaf.logistik', 'Leistungsteil', 'interleaf',
    ['page_break_mode'=>'before_after','text_align'=>'center'],
    $overrides + ['id'=>5,'offer_id'=>10,'content'=>pdfGenerationTestText('Alles zur Logistik auf einen Blick.')]);
$assert(Registry::kind($interleaf()) === 'interleaf' && Registry::isInterleaf($interleaf()), 'Editortyp Zwischenblatt nicht erkannt');
$assert(Registry::label('interleaf') === 'Zwischenblatt', 'Bezeichnung Zwischenblatt');
$assert(!Registry::isInterleaf(pdfDocumentTestBlock('custom.interleaf.x', 'Text', 'free_text')), 'Code allein macht keinen Freitext zum Zwischenblatt');
$assert(App\Services\OfferBlockCategoryService::deriveType('terms', 'interleaf', 'custom.interleaf.x') === 'content', 'Typableitung');

// 2. Strukturbereich: nur aktive Hauptbereiche ohne Überbaustein, sonst „general“.
$rules = array_column(App\Services\OfferStructureService::defaultRules(), null, 'area_key');
$rules['interleaf_terms'] = ['area_key'=>'interleaf_terms','label'=>'Zwischenblatt Bedingungen','parent_key'=>'','sort_order'=>790,'numbering_enabled'=>1,'is_superblock'=>0,'is_active'=>1];
$rules['interleaf_end'] = ['area_key'=>'interleaf_end','label'=>'Zwischenblatt Ende','parent_key'=>'','sort_order'=>990,'numbering_enabled'=>1,'is_superblock'=>0,'is_active'=>1];
$rules['interleaf_inactive'] = ['area_key'=>'interleaf_inactive','label'=>'Inaktiv','parent_key'=>'','sort_order'=>795,'numbering_enabled'=>1,'is_superblock'=>0,'is_active'=>0];
$layout = new OfferStructureLayout($rules);
foreach (['interleaf_terms'=>'interleaf_terms','general'=>'general','terms'=>'terms','road_freight'=>'general','logistics_container'=>'general',
    'contact_container'=>'general','front'=>'general','interleaf_inactive'=>'general','unbekannt'=>'general',''=>'general'] as $areaKey=>$expected) {
    $assert($layout->area($interleaf(['library_structure_area_key'=>$areaKey])) === $expected, 'Zwischenblatt-Bereich für '.$areaKey);
}
$assert($layout->area($interleaf(['structure_fixed_area_key'=>'road_freight','library_structure_area_key'=>'interleaf_terms'])) === 'interleaf_terms', 'Unzulässiger fixierter Bereich fällt auf zulässigen Katalogbereich zurück');
$assert(!$layout->isInterleafArea('road_freight') && !$layout->isInterleafArea('logistics_container') && $layout->isInterleafArea('interleaf_terms'), 'Bereichsprüfung');

// 3. Nummerierung und Reihenfolge: ohne Nummer, ohne Zählung, an der Strukturposition.
$text = static fn(int $id, string $code, string $title, array $o = []): array => pdfDocumentTestBlock($code, $title, 'free_text', [], $o + ['id'=>$id,'offer_id'=>10,'content'=>pdfGenerationTestText($title.' Inhalt')]);
$general = $text(2, 'custom.text.allgemein', 'Allgemeines');
$terms = $text(3, 'custom.text.bedingungen', 'Bedingungen', ['group_code'=>'terms']);
$middle = $interleaf(['library_structure_area_key'=>'interleaf_terms']);
$numbers = Numbering::visibleNumbers([$terms, $middle, $general], $layout);
$assert($numbers === [2=>'1', 5=>'', 3=>'2'] || ($numbers[2] === '1' && $numbers[5] === '' && $numbers[3] === '2' && count($numbers) === 3), 'Nummern: '.json_encode($numbers));
$ordered = Ordering::prepareInstances([$terms, $middle, $general], $layout);
$assert(array_column($ordered, 'id') === [2, 5, 3], 'Reihenfolge mit Zwischenblatt: '.json_encode(array_column($ordered, 'id')));
$assert($ordered[1]['display_number'] === '', 'Zwischenblatt ohne Nummer');
$second = $interleaf(['id'=>6,'title'=>'Zweites Blatt','library_structure_area_key'=>'interleaf_terms']);
$assert(array_column(Ordering::prepareInstances([$second, $terms, $middle, $general], $layout), 'id') === [2, 5, 6, 3], 'Zwei Zwischenblätter vor demselben Hauptpunkt');
$last = $interleaf(['id'=>7,'title'=>'Schlussblatt','library_structure_area_key'=>'interleaf_end']);
$assert(array_column(Ordering::prepareInstances([$last, $terms, $general], $layout), 'id') === [2, 3, 7], 'Zwischenblatt am Dokumentende');
$assert(Ordering::interleafAnchors([$terms, $general], $layout) === [], 'Ohne Zwischenblatt keine zusätzliche Strukturberechnung');
$assert(Numbering::isUnnumbered($middle) && !Numbering::isExempt($middle), 'Zwischenblatt ist unnummeriert, aber nicht Deckblattbereich');

// 3b. Angebote mit Leistungsgruppen (Nutzerentscheidung 10.11.2026): Platzierung über die bestehenden Pfeile
// (OfferManualOrder::move, Aktion move_arrow). Echter Aufruf auf einer isolierten SQLite-Datenbank.
$arrowPdo = new Pdo\Sqlite('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$arrowPdo->createFunction('NOW', static fn(): string => '2026-11-10 12:00:00', 0);
$arrowPdo->exec('CREATE TABLE offer_structure_rules(id INTEGER PRIMARY KEY,area_key TEXT,label TEXT,parent_key TEXT,sort_order INTEGER,numbering_enabled INTEGER,is_superblock INTEGER,is_active INTEGER)');
$arrowPdo->exec("INSERT INTO offer_structure_rules(area_key,label,parent_key,sort_order,numbering_enabled,is_superblock,is_active) VALUES('interleaf_terms','Zwischenblatt','',790,1,0,1)");
$arrowPdo->exec('CREATE TABLE offer_block_instances(id INTEGER PRIMARY KEY,offer_id INTEGER,data_json TEXT,updated_by INTEGER,updated_at TEXT)');
$groupRows = [
    $text(10, 'logistics.services', 'Ladeweg Straße', ['service_group_kind'=>'ltl','service_group_order'=>10,'is_enabled'=>1]),
    $text(11, 'custom.text.fracht', 'Fracht Straße', ['service_group_id'=>10,'service_group_order'=>10,'is_enabled'=>1]),
    $text(20, 'logistics.services', 'Ladeweg Schiene', ['service_group_kind'=>'intermodal','service_group_order'=>20,'is_enabled'=>1]),
    $text(21, 'custom.text.schiene', 'Fracht Schiene', ['service_group_id'=>20,'service_group_order'=>10,'is_enabled'=>1]),
    $middle + ['is_enabled'=>1],
    $terms + ['is_enabled'=>1],
];
foreach ($groupRows as $row) { $arrowPdo->prepare('INSERT INTO offer_block_instances(id,offer_id,data_json) VALUES(?,10,?)')->execute([(int)$row['id'], $row['data_json']]); }
$arrowLayout = OfferManualOrder::layout($arrowPdo, null);
$visibleIds = static fn(array $rows): array => array_map('intval', array_column(Ordering::prepareInstances($rows, $arrowLayout), 'id'));
$assert($visibleIds($groupRows) === [10, 11, 20, 21, 5, 3], 'Ausgang: Zwischenblatt hinter den Ladewegen ('.json_encode($visibleIds($groupRows)).')');
$directions = OfferManualOrder::directions($arrowLayout->units($groupRows));
$assert(!empty($directions[5]['up']) && !empty($directions[5]['down']), 'Pfeile für das Zwischenblatt aktiv');
$reload = static function(array $rows) use ($arrowPdo): array {
    $saved = $arrowPdo->query('SELECT id,data_json FROM offer_block_instances')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($rows as &$row) { $row['data_json'] = $saved[(int)$row['id']] ?? $row['data_json']; }
    return $rows;
};
$moved = OfferManualOrder::move($arrowPdo, 10, 104, $groupRows, ['block_id'=>5,'direction'=>'up'], null);
$assert($moved['moved'] === true, 'Pfeil nach oben verschiebt');
$groupRows = $reload($groupRows);
$assert($visibleIds($groupRows) === [10, 11, 5, 20, 21, 3], 'Zwischenblatt zwischen den Ladewegen: '.json_encode($visibleIds($groupRows)));
$numbersWithGroups = Numbering::visibleNumbers($groupRows, $arrowLayout);
$assert($numbersWithGroups[10] === '1' && $numbersWithGroups[11] === '1.1' && $numbersWithGroups[5] === '' && $numbersWithGroups[20] === '2' && $numbersWithGroups[3] === '3', 'Nummern mit Leistungsgruppen: '.json_encode($numbersWithGroups));
OfferManualOrder::move($arrowPdo, 10, 104, $groupRows, ['block_id'=>5,'direction'=>'up'], null);
$groupRows = $reload($groupRows);
$assert($visibleIds($groupRows) === [5, 10, 11, 20, 21, 3], 'Zwischenblatt vor allen Ladewegen: '.json_encode($visibleIds($groupRows)));

// Ohne Leistungsgruppen: dieselbe Pfeilaktion wirkt über die Sortieranker ebenso.
$arrowPdo->exec('DELETE FROM offer_block_instances');
$plainRows = [$general + ['is_enabled'=>1], $middle + ['is_enabled'=>1], $terms + ['is_enabled'=>1]];
foreach ($plainRows as $row) { $arrowPdo->prepare('INSERT INTO offer_block_instances(id,offer_id,data_json) VALUES(?,10,?)')->execute([(int)$row['id'], $row['data_json']]); }
OfferManualOrder::move($arrowPdo, 10, 104, $plainRows, ['block_id'=>5,'direction'=>'up'], null);
$plainRows = $reload($plainRows);
$assert($visibleIds($plainRows) === [5, 2, 3], 'Ohne Leistungsgruppen per Pfeil nach vorne: '.json_encode($visibleIds($plainRows)));

// 4. Vorlagenwert.
$assert(InterleafLayout::titleSize([]) === 28.0 && InterleafLayout::titleSize([InterleafLayout::COLUMN=>null]) === 28.0, 'Startwert 28 pt');
$assert(InterleafLayout::titleSize([InterleafLayout::COLUMN=>'40.5']) === 40.5, 'Gespeicherter Wert');
$assert(InterleafLayout::parseTitleSize('28') === 28.0 && InterleafLayout::parseTitleSize(' 28,5 ') === 28.5 && InterleafLayout::parseTitleSize('72') === 72.0, 'Formularwerte');
foreach (['11.9','72.1','abc','28.55','','1e2','-20',null,['28']] as $invalid) {
    $rejects(static fn() => InterleafLayout::parseTitleSize($invalid), 'Ungültiger Formularwert angenommen: '.json_encode($invalid));
}
$rejects(static fn() => InterleafLayout::titleSize([InterleafLayout::COLUMN=>'5']), 'Ungültiger gespeicherter Wert angenommen');
$assert(InterleafLayout::formatted(28.0) === '28' && InterleafLayout::formatted(28.5) === '28,5', 'Anzeigeformat');

// 5. Renderer: mittig bei kurzem Inhalt, fließend bei langem Inhalt, Überschrift maskiert.
$short = InterleafPdf::html('Logistik <b>&</b>', '<p>Kurz</p>', 32.0, 240.0, 180.0, 'Kurz');
$assert(str_contains($short, '<table class="pdf-interleaf"') && str_contains($short, 'height:240.00mm') && str_contains($short, 'vertical-align:middle'), 'Kurzer Inhalt wird vertikal zentriert');
$assert(str_contains($short, 'font-size:32.00pt') && str_contains($short, 'Logistik &lt;b&gt;&amp;&lt;/b&gt;'), 'Überschriftgröße und Maskierung');
$longText = str_repeat('Langer Absatz mit vielen Informationen zum Leistungsteil. ', 120);
$long = InterleafPdf::html('Logistik', '<p>'.$longText.'</p>', 28.0, 240.0, 180.0, $longText);
$assert(str_starts_with($long, '<div class="pdf-interleaf"') && !str_contains($long, '<table'), 'Langer Inhalt fließt ohne unteilbare Tabelle');
$assert(InterleafPdf::html('', '', 28.0, 240.0, 180.0, '') === '', 'Leeres Zwischenblatt erzeugt keinen Inhalt');

// 6. Wenzel-Dokument: eigene Seite, keine nummerierte Bausteinüberschrift.
$offer = pdfGenerationTestOffer();
$settings = ['font_family'=>'dejavusans','font_size_base'=>10,'font_size_heading'=>16,'margin_top'=>20,'margin_bottom'=>20,'margin_left'=>15,'margin_right'=>15];
$base = pdfGenerationTestRows();
$withMiddle = $base; array_splice($withMiddle['blocks'], 2, 0, [$interleaf()]);
$withLast = $base; $withLast['blocks'][] = $interleaf();
$bodyBase = Renderer::bodyHtml($offer, $base, $settings, 104);
$bodyMiddle = Renderer::bodyHtml($offer, $withMiddle, $settings + ['interleaf_title_size'=>32.0], 104);
$bodyLast = Renderer::bodyHtml($offer, $withLast, $settings, 104);
$assert(substr_count($bodyMiddle, $marker) === substr_count($bodyBase, $marker) + 2, 'Zwischenblatt in der Mitte: Umbruch davor und danach');
$assert(substr_count($bodyLast, $marker) === substr_count($bodyBase, $marker) + 1 && !str_ends_with($bodyLast, $marker), 'Zwischenblatt am Ende: keine leere Schlussseite');
$assert(str_contains($bodyMiddle, 'font-size:32.00pt') && str_contains($bodyLast, 'font-size:28.00pt'), 'Überschriftgröße aus Vorlage bzw. Startwert');
$assert(!str_contains($bodyMiddle, 'pdf-block-title">Leistungsteil') && str_contains($bodyMiddle, '>Leistungsteil</div>'), 'Große Überschrift statt Bausteintitel');
$assert(str_contains($bodyMiddle, 'Alles zur Logistik auf einen Blick.'), 'Freitext fehlt');
$assert(str_contains($bodyMiddle, '1 Leistungen') && str_contains($bodyMiddle, '2 Konditionen'), 'Nummern der übrigen Bausteine unverändert');

// 7. Echte mPDF-Ausgabe (simpleTables wie produktiv): Seitenzahl, eigene Seite, vertikale Mitte.
$tmp = sys_get_temp_dir().'/weconnect-interleaf-'.bin2hex(random_bytes(4));
mkdir($tmp);
$pdfPages = static function(string $binary) use ($tmp): array {
    file_put_contents($tmp.'/doc.pdf', $binary);
    exec('pdftotext -layout '.escapeshellarg($tmp.'/doc.pdf').' '.escapeshellarg($tmp.'/doc.txt'), $out, $rc);
    if ($rc !== 0) { throw new RuntimeException('pdftotext fehlgeschlagen'); }
    return explode("\f", rtrim((string)file_get_contents($tmp.'/doc.txt'), "\f"));
};
$titleY = static function(string $binary, string $word) use ($tmp): array {
    file_put_contents($tmp.'/doc.pdf', $binary);
    exec('pdftotext -bbox '.escapeshellarg($tmp.'/doc.pdf').' '.escapeshellarg($tmp.'/bbox.html'), $out, $rc);
    $html = (string)file_get_contents($tmp.'/bbox.html');
    preg_match_all('~<page width="([\d.]+)" height="([\d.]+)">(.*?)</page>~s', $html, $pages, PREG_SET_ORDER);
    foreach ($pages as $index => $page) {
        if (preg_match('~<word xMin="([\d.]+)" yMin="([\d.]+)" xMax="([\d.]+)" yMax="([\d.]+)">'.preg_quote($word, '~').'</word>~', $page[3], $m)) {
            return ['page'=>$index, 'center_y'=>((float)$m[2] + (float)$m[4]) / 2 / (float)$page[2], 'center_x'=>((float)$m[1] + (float)$m[3]) / 2 / (float)$page[1]];
        }
    }
    throw new RuntimeException('Wort im PDF nicht gefunden: '.$word);
};
try {
    $pagesBase = $pdfPages(App\Services\OfferPdfGenerationService::render($contactPdo, $offer, $base, $settings, null, 104));
    $binaryMiddle = App\Services\OfferPdfGenerationService::render($contactPdo, $offer, $withMiddle, $settings, null, 104);
    $pagesMiddle = $pdfPages($binaryMiddle);
    $pagesLast = $pdfPages(App\Services\OfferPdfGenerationService::render($contactPdo, $offer, $withLast, $settings, null, 104));
    $assert(count($pagesMiddle) === count($pagesBase) + 2, 'Wenzel-PDF Mitte: zwei zusätzliche Seiten ('.count($pagesBase).' → '.count($pagesMiddle).')');
    $assert(count($pagesLast) === count($pagesBase) + 1, 'Wenzel-PDF Ende: genau eine zusätzliche Seite, keine Leerseite');
    $position = $titleY($binaryMiddle, 'Leistungsteil');
    $own = $pagesMiddle[$position['page']];
    $assert(str_contains($own, 'Alles zur Logistik') && !str_contains($own, 'Leistungen') && !str_contains($own, 'Konditionen'), 'Zwischenblatt steht allein auf seiner Seite');
    $assert(str_contains($pagesMiddle[$position['page'] - 1], 'Leistungen') && str_contains($pagesMiddle[$position['page'] + 1], 'Konditionen'), 'Vorher/nachher auf eigenen Seiten');
    $assert($position['center_y'] > 0.38 && $position['center_y'] < 0.58, 'Überschrift vertikal mittig: '.round($position['center_y'], 3));
    $assert($position['center_x'] > 0.42 && $position['center_x'] < 0.58, 'Überschrift horizontal mittig: '.round($position['center_x'], 3));
    foreach ($pagesMiddle as $index => $page) { $assert(trim(preg_replace('/\s+/', ' ', $page)) !== '', 'Leere Seite '.($index + 1)); }
} finally {
    array_map('unlink', glob($tmp.'/*') ?: []);
    rmdir($tmp);
}
echo "offer interleaf block test passed\n";
