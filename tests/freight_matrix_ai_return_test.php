<?php
declare(strict_types=1);
function backCheck(bool $ok, string $why): void { if (!$ok) throw new RuntimeException($why); }
function fixture(string $file, array $get): DOMDocument {
    $code = '$_GET='.var_export($get, true).'; require '.var_export(__DIR__.'/support/'.$file, true).';';
    $process = proc_open([PHP_BINARY, '-r', $code], [1=>['pipe','w'], 2=>['pipe','w']], $pipes);
    $html = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    backCheck(proc_close($process) === 0, 'Fixture failed: '.$err);
    $dom = new DOMDocument(); @$dom->loadHTML($html); return $dom;
}
foreach (['', '1'] as $error) {
    $dom = fixture('freight_matrix_ai_page.php', ['error'=>$error]); $xpath = new DOMXPath($dom);
    $links = $xpath->query('//header//a[contains(@class,"wc-page-header__back")]');
    backCheck($links->length === 1, 'Exactly one header back action required');
    $back = $links->item(0); $url = parse_url($back->getAttribute('href')); parse_str($url['query'], $query);
    backCheck($url['path'] === '/system/offers/freight/' && $url['fragment'] === 'freight-excel-import', 'Wrong destination');
    backCheck($query === ['offer_id'=>'1','block_instance_id'=>'120','freight_import_return'=>'1','detail_full'=>'1'], 'Context or full GET navigation missing');
    backCheck($back->getAttribute('data-detail-pane-disabled') === '1', 'Back action intercepted as detail pane');
}
foreach ([''=>false, '1'=>true, 'unexpected'=>false] as $return => $open) {
    $dom = fixture('offer_freight_texts_page.php', ['freight_import_return'=>(string)$return]);
    $import = $dom->getElementById('freight-excel-import');
    backCheck($import instanceof DOMElement && $import->hasAttribute('open') === $open, 'Import panel opening differs');
    $form = (new DOMXPath($dom))->query('//form[@data-freight-ai-import]')->item(0);
    backCheck($form->getAttribute('action') === '/system/offers/freight/?offer_id=1&block_instance_id=120', 'POST action must stay distinct from return GET');
}
echo "AI return: error/success header, offer/block context, full navigation, import opening and unchanged POST target passed\n";
