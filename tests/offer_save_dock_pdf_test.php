<?php
declare(strict_types=1);
// Nutzerauftrag 12.11.2026: PDF-Icon ganz links in beiden Bausteinleisten (Bausteinbearbeitung, Frachtkosten).
function pdfDockCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function pdfDockHtml(array $command, array $env = []): DOMXPath {
    $process = proc_open($command, [1=>['pipe','w'], 2=>['pipe','w']], $pipes, null, $env + getenv());
    $html = stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    pdfDockCheck(proc_close($process) === 0 && $errors === '', implode(' ', $command).': '.$errors);
    $dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html); return new DOMXPath($dom);
}
$dock = '//*[contains(@class,"w-block-save-dock__actions")]';
$block = fn(array $env) => pdfDockHtml([PHP_BINARY, __DIR__.'/support/intermodal_fixed_page.php', 'block'], $env);
$freight = fn(string $query) => pdfDockHtml([PHP_BINARY, __DIR__.'/support/offer_freight_save_dock_page.php', $query]);

// Ohne Recht bleibt die Leiste unverändert.
pdfDockCheck($block([])->query('//*[@data-offer-pdf-url]')->length === 0, 'Block: PDF action without right');
pdfDockCheck($block([])->query('//*[contains(@class,"w-block-save-dock__info--pdf")]')->length === 0, 'Block: status row unchanged without right');
pdfDockCheck($freight('status=open')->query('//*[@data-offer-pdf-url]')->length === 0, 'Freight: PDF action without right');

foreach (['block' => $block(['WC_FIXTURE_PDF' => '1']), 'freight' => $freight('status=open&pdf=1')] as $mode => $x) {
    $id = $mode === 'block' ? 486 : 10;
    $all = $x->query('//*[@data-offer-pdf-url]');
    pdfDockCheck($all->length === 1, $mode.': exactly one PDF action');
    $pdf = $all->item(0);
    $info = $x->query('//*[contains(@class,"w-block-save-dock__info") and contains(@class,"w-block-save-dock__info--pdf")]')->item(0);
    pdfDockCheck($info !== null && $pdf->parentNode->isSameNode($info), $mode.': PDF action in status area');
    $firstElement = $x->query('./*[1]', $info)->item(0);
    pdfDockCheck($firstElement->isSameNode($pdf), $mode.': PDF action left of "Bearbeitungsstatus"');
    pdfDockCheck(str_contains($pdf->getAttribute('class'), 'w-block-action--pdf-status'), $mode.': placement class');
    pdfDockCheck($x->query($dock.'//*[@data-offer-pdf-url]')->length === 0, $mode.': icon bar unchanged');
    pdfDockCheck($pdf->getAttribute('type') === 'submit' && $pdf->getAttribute('data-offer-pdf-url') === '/system/offers/pdf?id='.$id, $mode.': PDF target');
    pdfDockCheck($pdf->getAttribute('data-offer-pdf-target') === 'wc-offer-pdf-'.$id, $mode.': same named tab as offer page');
    pdfDockCheck(trim($pdf->textContent) === 'Speichern und PDF öffnen' && $pdf->getAttribute('title') !== '', $mode.': label/tooltip');
    pdfDockCheck($x->query('./span[@uk-icon="file-pdf"][@aria-hidden="true"]', $pdf)->length === 1, $mode.': icon');
    pdfDockCheck(!$pdf->hasAttribute('data-offer-pdf-saved'), $mode.': not saved yet');
    if ($mode === 'block') {
        pdfDockCheck($pdf->getAttribute('name') === 'save_action' && $pdf->getAttribute('value') === 'save' && str_contains($pdf->getAttribute('onclick'), "f.value='save'"), 'Block: saves like save button');
        pdfDockCheck($x->query('//button[@name="save_action"]')->length === 6, 'Block: existing save buttons kept');
    } else {
        pdfDockCheck($pdf->getAttribute('form') === 'customerMatrixForm' && $pdf->getAttribute('name') === 'matrix_submit_action' && $pdf->getAttribute('value') === 'save_offer_matrix', 'Freight: saves like save button');
        pdfDockCheck($x->query($dock.'/button')->length === 5, 'Freight: existing save buttons kept');
    }
    pdfDockCheck($x->query('//script[contains(@src,"/assets/admin/offer-save-dock-pdf.js?v=")]')->length === 1, $mode.': versioned asset');
}
pdfDockCheck($block(['WC_FIXTURE_PDF' => '1', 'WC_FIXTURE_SAVED' => '1'])->query('//*[@data-offer-pdf-saved="1"]')->length === 1, 'Block: saved marker');
pdfDockCheck($freight('status=open&pdf=1&customer_matrix_saved=1')->query('//*[@data-offer-pdf-saved="1"]')->length === 1, 'Freight: saved marker');
echo "PASS save dock PDF action: hidden without right, leftmost before status, save semantics, named tab, saved marker, versioned asset (block + freight).\n";
