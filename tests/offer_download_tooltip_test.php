<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

use App\Views\OfferStatusRenderer;

function downloadTooltipAssert(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}
$rows = OfferStatusRenderer::rows([['status'=>'downloaded', 'downloaded_at'=>'2026-09-21 14:07:53']], []);
$dom = new DOMDocument();
@$dom->loadHTML('<?xml encoding="UTF-8">'.$rows[0]['status_html']);
$badge = $dom->getElementsByTagName('span')[0];
$expected = 'Zuletzt heruntergeladen am 21.09.2026 um 14:07 Uhr';
downloadTooltipAssert($badge->textContent === 'Heruntergeladen', 'Badge label changed.');
downloadTooltipAssert($badge->getAttribute('title') === $expected, 'Download timestamp missing.');
downloadTooltipAssert($badge->getAttribute('tabindex') === '0', 'Tooltip must be keyboard reachable.');
downloadTooltipAssert(str_contains($badge->getAttribute('aria-label'), $expected), 'Accessible timestamp missing.');
$tooltip = json_decode($badge->getAttribute('uk-tooltip'), true, 512, JSON_THROW_ON_ERROR);
downloadTooltipAssert($tooltip['title'] === $expected, 'UIkit tooltip timestamp differs.');
foreach ([null, '', '0000-00-00 00:00:00', '2026-02-30 12:00:00', '<img src=x onerror=alert(1)>'] as $invalid) {
    $html = OfferStatusRenderer::badge('downloaded', [], null, $invalid);
    downloadTooltipAssert(!str_contains($html, 'uk-tooltip') && !str_contains($html, '<img'), 'Invalid timestamp must not create a tooltip.');
}
downloadTooltipAssert(!str_contains(OfferStatusRenderer::badge('sent', [], null, '2026-09-21 14:07:53'), 'uk-tooltip'), 'Other statuses must remain unchanged.');
echo "offer_download_tooltip_test: OK\n";

foreach (['accepted', 'angenommen'] as $status) {
    $rows = OfferStatusRenderer::rows([['status'=>$status, 'accepted_at'=>'2026-09-20 09:05:00', 'customer_response_status'=>'accepted', 'customer_response_at'=>'2026-09-21 10:10:00']], []);
    downloadTooltipAssert(str_contains($rows[0]['status_html'], 'Angenommen am 20.09.2026 um 09:05 Uhr'), 'Acceptance timestamp must take priority, including aliases.');
}
$rows = OfferStatusRenderer::rows([['status'=>'accepted', 'customer_response_status'=>'accepted', 'customer_response_at'=>'2026-09-21 10:10:00']], []);
downloadTooltipAssert(str_contains($rows[0]['status_html'], 'Angenommen am 21.09.2026 um 10:10 Uhr'), 'Accepted customer response fallback missing.');
foreach ([['status'=>'accepted'], ['status'=>'accepted', 'customer_response_status'=>'rejected', 'customer_response_at'=>'2026-09-21 10:10:00'], ['status'=>'accepted', 'accepted_at'=>'0000-00-00 00:00:00']] as $offer) {
    $rows = OfferStatusRenderer::rows([$offer], []);
    downloadTooltipAssert(!str_contains($rows[0]['status_html'], 'uk-tooltip'), 'Missing or unrelated acceptance date must not be displayed.');
}
echo "offer_acceptance_tooltip_test: OK\n";
