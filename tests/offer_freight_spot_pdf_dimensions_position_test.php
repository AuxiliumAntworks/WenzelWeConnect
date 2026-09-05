<?php
declare(strict_types=1);

require __DIR__.'/support/offer_freight_spot_bootstrap.php';

use App\Services\OfferFreightSpotService;
use App\Views\OfferFreightSpotRenderer;

// Assert the actual rendered cells, including escaped customer content and
// legacy dimensions, rather than inspecting PHP source layout.
foreach ([false, true] as $showUnitPrice) {
    $row = [
        'quantity' => '2', 'loading_unit_code' => 'custom',
        'loading_unit_label' => 'Sonderformat', 'weight_kg' => '400',
        'pallet_height_cm' => '160', 'price' => '85,00',
        'description' => "Hinweis <Kunde>\nAbmessungen: 120 × 80 cm",
    ];
    $rows = OfferFreightSpotService::normalizeRows([$row]);
    if ($rows[0]['dimensions'] !== '120 × 80 cm') {
        throw new RuntimeException('Legacy dimensions were not recovered.');
    }
    $html = OfferFreightSpotRenderer::html([
        'spot_rows' => $rows, 'spot_show_unit_prices_pdf' => $showUnitPrice,
    ]);
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($dom);
    $cell = $xpath->query('//td[contains(., "Größe:")]');
    // There is exactly one size cell; it follows the loading-unit cell.
    if ($cell->length !== 1) { throw new RuntimeException('Dimensions duplicated or missing in PDF.'); }
    $text = $cell->item(0)->textContent;
    if (!preg_match('/Gewicht: 400 kg.*Höhe: 160 cm.*Größe: 120 × 80 cm/s', $text)) {
        throw new RuntimeException('Dimensions must follow weight and height.');
    }
    $loadingCell = $cell->item(0)->previousSibling;
    if (!str_contains($loadingCell->textContent, 'Sonderformat') || str_contains($loadingCell->textContent, '120')) {
        throw new RuntimeException('Dimensions leaked into loading-unit cell.');
    }
    if (!str_contains($html, 'Hinweis &lt;Kunde&gt;') || substr_count($html, '120 × 80 cm') !== 1) {
        throw new RuntimeException('Description escaping or dimension deduplication failed.');
    }
    if (str_contains($html, '>Einzelpreis</th>') !== $showUnitPrice) {
        throw new RuntimeException('Unit-price column setting ignored.');
    }
}

$descriptionCases = [
    ['description'=>"Hinweis\nAbmessungen: 120 × 80 cm", 'dimensions'=>'', 'expected'=>['Hinweis']],
    ['description'=>'Hinweis; Größe 120 x 80 cm', 'dimensions'=>'120 × 80 cm', 'expected'=>['Hinweis']],
    ['description'=>'Maße: 120*80 cm', 'dimensions'=>'', 'expected'=>[]],
    ['description'=>'Hinweis; Abmessungen (L×B×H): 120 × 80 × 160 cm', 'dimensions'=>'120 × 80 × 160 cm', 'expected'=>['Hinweis']],
    ['description'=>'Abmessungen L x B x H: 1200 x 800 x 1600 mm', 'dimensions'=>'', 'expected'=>[]],
];
foreach ($descriptionCases as $case) {
    $actual = OfferFreightSpotRenderer::cleanDescriptionLines($case);
    if ($actual !== $case['expected']) {
        throw new RuntimeException('SPOT PDF description still contains dimensions: '.json_encode($actual, JSON_UNESCAPED_UNICODE));
    }
}

echo "offer freight SPOT PDF dimension position test passed\n";
