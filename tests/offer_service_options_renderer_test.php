<?php
declare(strict_types=1);
require __DIR__.'/support/offer_service_options_fixture.php';

use App\Services\OfferServiceOptionsService as Options;
use App\Views\OfferServiceOptionsRenderer as Renderer;

$assert = static function (bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$block = ['id'=>10,'offer_id'=>1,'block_code'=>'surcharge.additional_services'];
$item = Options::normalizeItem(['title'=>'Ladehilfe <Vertrag>', 'description'=>"Hinweis <Kunde>\nZweite Zeile", 'price_mode'=>'percent_freight', 'price_value'=>'8,5','minimum_value'=>'25','countries'=>['AT'],'category_codes'=>['ltl']]);
$data = ['service_options_source'=>'offer_snapshot','service_options'=>[$item]];
$countryOptions=App\Services\OfferCountryChoiceService::options(App\Core\Database::pdo());
$pdf = Renderer::pdfHtml($block, Options::outputItems($block, $data), $countryOptions);
$assert(str_contains($pdf, 'service-options-compact') && str_contains($pdf, 'Ladehilfe &lt;Vertrag&gt;') && str_contains($pdf, 'Hinweis &lt;Kunde&gt;'), 'PDF escaping or layout changed.');
$assert(str_contains($pdf, '8,50 %</div>') && str_contains($pdf, 'der Frachtkosten, mind. € 25,00</div>') && str_contains($pdf, 'Gültig für: Österreich'), 'Additional-service PDF omitted price or country restrictions.');
$plain = Renderer::plain($block, Options::outputItems($block, $data), $countryOptions);
$assert(str_contains($plain, "Hinweis <Kunde>\nZweite Zeile") && str_contains($plain, 'Gültig für Länder: Österreich'), 'Plain-text output lost content.');
$scale = Renderer::scaleRowsPdfHtml(['scale_rows'=>[
    ['label'=>'A < 2','runtime'=>'24h','price'=>'€ 5','note'=>'Hinweis & Test'],
    ['label'=>'B','runtime'=>'48h'],['label'=>'C','runtime'=>'72h'],['label'=>'D','runtime'=>'96h'],
]], 10, 8);
$dom = new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$scale, LIBXML_NOERROR|LIBXML_NOWARNING);
$xpath = new DOMXPath($dom);
$assert($xpath->query('//tr')->length === 2 && $xpath->query('//td')->length === 6, 'Scale grid no longer completes three columns.');
$assert(str_contains($scale, 'A &lt; 2') && str_contains($scale, 'Hinweis &amp; Test'), 'Scale data was not escaped.');
$assert(Renderer::scaleRowsPdfHtml(['scale_rows'=>[]], 10, 8) === '', 'Empty scales generated markup.');
$assert(Renderer::descriptionHtml('Zeile <A>') === 'Zeile &lt;A&gt;', 'Plain description escaping changed.');

$transitBlock = ['id'=>11,'offer_id'=>1,'block_code'=>'surcharge.transit_time'];
$transitForm = Renderer::optionsFormHtml(App\Services\OfferServiceOptionsService::formData([], 'service', $transitBlock, ['selected_service_id'=>2]));
$dom = new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$transitForm, LIBXML_NOERROR|LIBXML_NOWARNING);$xpath = new DOMXPath($dom);
$assert($xpath->query('//select[@name="selected_service_id"]/option')->length === 1 && $xpath->query('//select[@name="selected_service_id"]/option[@selected]')->item(0)->getAttribute('value') === '1', 'Transit editor exposed invalid services.');
$assert($xpath->query('//select[@data-service-filter="country" and @data-country-select="1" and @disabled]/option[@selected and @value="AT"]')->length === 1, 'Country filter must show the effective country using the common country control.');
$assert($xpath->query('//select[@data-service-filter="freight-type"]/option[@selected and @value="ltl"]')->length === 1, 'Freight filter differs from the service query.');
$assert($xpath->query('//select[@data-service-filter="service-type"]/option[@selected and @value="transit_time"]')->length === 1, 'Transit type filter is missing.');
$assert($xpath->query('//*[@data-transit-time-service-editor]/*[contains(concat(" ",normalize-space(@class)," ")," wc-focus-surface ")]')->length === 1, 'Included service must use exactly one shared focus surface.');
$assert($xpath->query('//*[@data-transit-time-service-preview]//*[contains(concat(" ",normalize-space(@class)," ")," uk-card ")]')->length === 0, 'Focus surface must not contain nested preview cards.');
$heading = $xpath->query('//select[@name="selected_service_id"]')->item(0)->getAttribute('aria-labelledby');
$assert($xpath->query('//*[@id="'.$heading.'"]')->length === 1, 'Included service select must have an accessible heading.');
$assert(str_contains($transitForm,'data-transit-time-service-preview="1"') && !str_contains($transitForm,'data-transit-time-service-preview="2"'), 'Transit preview bypassed country filter.');
$central = Renderer::optionsFormHtml(App\Services\OfferServiceOptionsService::formData([], 'service', $block, []));
$assert(str_contains($central, 'Leistungen übernehmen und bearbeiten') && str_contains($central, 'Ladehilfe') && !str_contains($central,'FTL Extra'), 'Central takeover view changed.');
$assert(str_contains(Renderer::optionsFormHtml(App\Services\OfferServiceOptionsService::formData([], 'default_service')), 'Zentrale Leistungsdatenbasis'), 'Default-block settings notice missing.');
$form = Renderer::optionsFormHtml(App\Services\OfferServiceOptionsService::formData([$item], 'service', $block, $data));
$dom = new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$form, LIBXML_NOERROR|LIBXML_NOWARNING);$xpath = new DOMXPath($dom);
$assert($xpath->query('//input[@name="service_price_value[0]"]')->item(0)->getAttribute('value') === '8.50', 'Snapshot editor lost saved price.');
$assert($xpath->query('//input[@name="service_minimum_value[0]"]')->item(0)->getAttribute('value') === '25.00', 'Snapshot editor lost minimum price.');
$assert($xpath->query('//input[@name="service_category_codes_text[0]"]')->item(0)->getAttribute('value') === 'ltl', 'Snapshot editor lost category snapshot.');
$script = $xpath->query('//script[@data-service-root]')->item(0);
$assert($script && $script->getAttribute('src') === '/assets/admin/offer-service-options.js?v='.substr(hash_file('sha256', __DIR__.'/../public/assets/admin/offer-service-options.js'), 0, 16) && trim($script->textContent) === '', 'Editor script was not externalized.');
$assert($xpath->query('//*[@id="'.$script->getAttribute('data-service-root').'"]')->length === 1, 'Editor script targets a missing root.');
$assert($xpath->query('//template[@data-service-template]')->length === 1, 'Add-service template missing.');
$sortScript = $xpath->query('//script[starts-with(@src, "/assets/admin/accordion-sort.js?v=")]')->item(0);
$assert($sortScript && $sortScript->getAttribute('src') === '/assets/admin/accordion-sort.js?v='.substr(hash_file('sha256', __DIR__.'/../public/assets/admin/accordion-sort.js'), 0, 16), 'Shared sort asset must be content-versioned.');
$assert($xpath->query('//summary/button[@type="button" and @data-accordion-sort-handle and @disabled and @aria-label and @title]/span[@aria-hidden="true"]')->length === 2, 'Existing and new rows need accessible non-submitting handles, disabled until initialized.');
$assert(!str_contains($transitForm, 'data-accordion-sort-handle') && !str_contains($central, 'data-accordion-sort-handle'), 'Sorting exposed outside editable additional services.');

$assert($xpath->query('//details[@data-service-row and not(@open) and not(@name)]')->length === 2, 'Existing and new additional services must start independently collapsed.');
$assert($xpath->query('//details/summary/*[@data-service-summary-title]')->length === 0 && $xpath->query('//details/summary//*[@data-service-summary-title]')->length === 2, 'Shared accordion heading is missing.');
$assert(str_contains($form, 'Ladehilfe &lt;Vertrag&gt;</span>') && str_contains($form, '8,50 % der Frachtkosten, mind. € 25,00</span>'), 'Accordion summary lost escaped title or price semantics.');
$flat = Renderer::rowHtml($item, 0, 'service');
$accordion = Renderer::rowHtml($item, 0, 'service', true);
$fields = static function (string $html): array {
    $dom = new DOMDocument(); $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR|LIBXML_NOWARNING);
    $xpath = new DOMXPath($dom); $out = [];
    foreach ($xpath->query('//input|//select|//textarea') as $field) { $out[] = $dom->saveHTML($field); }
    return $out;
};
$assert($fields($flat) === $fields($accordion) && count($fields($accordion)) === 12, 'Accordion changed form fields, values or order.');
$assert(!str_contains($flat, '<details') && !str_contains($transitForm, 'data-service-summary-title'), 'Unrequested form context changed.');
foreach (['0'=>'€ 0,00 je Lieferung', ''=>'kein Aufpreis'] as $value=>$label) {
    $assert(str_contains(Renderer::rowHtml(['price_value'=>$value], 0, 'service', true), $label.'</span>'), 'Zero or empty-price summary changed.');
}
echo "offer service options renderer test passed\n";
