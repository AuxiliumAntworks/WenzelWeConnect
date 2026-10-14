<?php
declare(strict_types=1);
function textViewCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
foreach (['filled', 'empty', 'error', 'no-matrix'] as $state) {
    $code = '$_GET["state"]='.var_export($state, true).';require '.var_export(__DIR__.'/support/offer_freight_texts_page.php', true).';';
    $process = proc_open([PHP_BINARY, '-r', $code], [1=>['pipe','w'], 2=>['pipe','w']], $pipes);
    $html = stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    textViewCheck(proc_close($process) === 0 && $errors === '', $state.': '.$errors);
    $dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html); $x = new DOMXPath($dom);
    textViewCheck($x->query('//form[@id="customerMatrixForm"]')->length === 1, 'One matrix form required');
    textViewCheck($x->query('//form//form')->length === 0, 'Nested forms');
    foreach (['content', 'post_content', 'title', 'text_align', 'page_break_mode', 'freight_text_present', 'freight_text_revision'] as $name) {
        textViewCheck($x->query('//*[@name="'.$name.'"][@form="customerMatrixForm"]')->length === 1, 'Missing form association: '.$name);
    }
    textViewCheck($x->query('//textarea[@form="customerMatrixForm"]')->length === 2, 'Both existing editors required');
    textViewCheck($x->query('//header//a[contains(@class,"wc-page-header__back")]')->length === 1, 'Header return required');
    textViewCheck($x->query('//div[contains(@class,"w-block-save-dock__actions")]/button')->length === 5, 'Save commands missing');
    textViewCheck($x->query('//form[@id="freightBlockDefaultsForm"][@action="/system/offers/block-edit/"]')->length === 1, 'Legacy defaults endpoint missing');
    textViewCheck($x->query('//script[contains(@src,"offer-freight-texts.js?v=")]')->length === 1, 'Asset version missing');
    textViewCheck($x->query('//form[@id="customerMatrixForm"]//input[starts-with(@name,"offer_line_price")]')->length === ($state === 'no-matrix' ? 0 : 4), 'Existing matrix form changed');
    textViewCheck($x->query('//*[@id="freight-text-error"]')->length === ($state === 'error' ? 1 : 0), 'Conflict state missing');
}
echo "PASS freight text view: stored/empty/conflict/no-matrix, form ownership, old matrix controls, header, save commands and versioned asset.\n";
