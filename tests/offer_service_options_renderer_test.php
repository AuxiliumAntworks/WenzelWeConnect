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
$assert(str_contains($pdf, '8,50 % der Frachtkostentabelle, mind. € 25,00') && str_contains($pdf, 'Gültig für: Österreich'), 'Additional-service PDF omitted price or country restrictions.');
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
$script = $xpath->query('//script')->item(0);
$assert($script && $script->getAttribute('src') === '/assets/admin/offer-service-options.js?v=1' && trim($script->textContent) === '', 'Editor script was not externalized.');
$assert($xpath->query('//*[@id="'.$script->getAttribute('data-service-root').'"]')->length === 1, 'Editor script targets a missing root.');
$assert($xpath->query('//template[@data-service-template]')->length === 1, 'Add-service template missing.');
echo "offer service options renderer test passed\n";
