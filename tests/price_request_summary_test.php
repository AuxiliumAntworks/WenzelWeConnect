<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require __DIR__.'/support/price_request_summary_data.php';
function summaryAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$view = new App\Views\ViewRenderer();
foreach (['standard', 'custom', 'empty', 'long', 'multiple'] as $scenario) {
    $data = priceRequestSummaryData($scenario);
    $original = $data;
    $html = $view->render('offers/price-request-detail-summary', $data);
    summaryAssert($data === $original, 'Rendering does not change request data');
    summaryAssert(str_contains($html, 'Preisanfrage #16') && str_contains($html, 'In Bearbeitung') && str_contains($html, 'Stückgut'), 'Identifier, status and type retained');
    summaryAssert(str_contains($html, '0 Preisantworten') && str_contains($html, '0 abgelehnt · 1 offen'), 'Response counts retained');
    summaryAssert(!str_contains($html, 'w-pr-detail-hero') && str_contains($html, 'wc-focus-surface'), 'Shared light focus surface');
    if ($scenario === 'empty') {
        summaryAssert(str_contains($html, 'Relation noch nicht vollständig angegeben'), 'Missing route is explicit');
    } else {
        summaryAssert(substr_count($html, 'Grazer Straße 54a') === 1, 'Address appears once in summary');
        summaryAssert(str_contains($html, '<dt>Von</dt>') && str_contains($html, '<dt>Nach</dt>'), 'Route has clear direction labels');
        summaryAssert(str_contains($html, 'Österreich') && !str_contains($html, '(AT)'), 'Country names without ISO suffix');
    }
    if ($scenario === 'custom') summaryAssert(str_contains($html, 'Sonderauftrag &lt;Palette&gt; &amp; Terminfixierung') && !str_contains($html, '<Palette>'), 'Custom title retained and escaped');
    else summaryAssert(!str_contains($html, e($data['r']['title'])), 'Generated title does not repeat route');
    if ($scenario === 'multiple') summaryAssert(str_contains($html, '+1 weitere'), 'Additional relations indicator retained');
}
$service = file_get_contents(__DIR__.'/../app/Services/OfferPriceRequestService.php');
summaryAssert(str_contains($service, "render('offers/price-request-detail-summary'") && !str_contains($service, 'w-pr-detail-hero'), 'Detail uses summary view');
echo "Price request summary: duplicate route, custom titles, missing/long routes, multiple relations and escaping passed.\n";
