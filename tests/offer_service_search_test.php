<?php
declare(strict_types=1);

define('SERVICE_SEARCH_TEST_NO_RENDER', true);
require __DIR__.'/support/offer_service_search_page.php';

use App\Services\OfferServiceSearch;
use App\Services\OfferServicesSettingsService;

function searchAssert(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function searchPage(array $query, string $path = '/system/settings/services'): DOMXPath {
    $_GET = $query;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    ob_start();
    try { (new OfferServicesSettingsService())->handle($path); $html = ob_get_contents(); }
    finally { ob_end_clean(); }
    $doc = new DOMDocument();
    @$doc->loadHTML('<?xml encoding="UTF-8">'.$html);
    return new DOMXPath($doc);
}
function searchTitles(DOMXPath $page): array {
    return array_map(static fn(DOMNode $n): string => $n->textContent,
        iterator_to_array($page->query('//table//div[@class="w-services-title"]')));
}

foreach ([
    [[], 6], [['q'=>''], 6], [['q'=>" \t\n "], 6], [['q'=>['invalid']], 6],
    [['q'=>'ÖSTERREICHISCHE'], 1], [['q'=>'rampe'], 1], [['q'=>'palette'], 1],
    [['q'=>'24/48h'], 6], [['q'=>'Ladehilfe PALETTE rampe'], 1],
    [['q'=>'Ladehilfe fehlt'], 0], [['q'=>'%'], 0], [['q'=>'0'], 0],
    [['q'=>'Extra','freight_type'=>'ltl','type_category'=>'additional_service','sector'=>'road'], 0],
    [['q'=>'Extra','freight_type'=>'ftl','type_category'=>'additional_service','sector'=>'road'], 1],
    [['q'=>'Archiviert','sector'=>'road'], 1], [['q'=>'Extra','sector'=>'sea'], 1],
] as [$query, $expected]) {
    $beforeReads = $serviceOptionsPdo->catalogReads;
    $page = searchPage($query);
    searchAssert(count(searchTitles($page)) === $expected, 'Wrong count: '.json_encode($query));
    searchAssert($serviceOptionsPdo->catalogReads - $beforeReads === 1, 'Search must use the existing single catalog query');
}

$query = ['q'=>'Ladehilfe palette', 'freight_type'=>'ltl', 'type_category'=>'additional_service', 'sector'=>'road'];
foreach (['/system/settings/services','/system/offers/services'] as $path) {
    $page = searchPage($query, $path);
    searchAssert(searchTitles($page) === ['Österreichische Ladehilfe'], 'Combined filters');
    foreach ($page->query('//a[@title="Bearbeiten"] | //div[@class="w-services-tools"]/a') as $link) {
        parse_str((string)parse_url($link->getAttribute('href'), PHP_URL_QUERY), $params);
        searchAssert(array_diff_assoc($query, $params) === [], 'Link loses filters');
        searchAssert(parse_url($link->getAttribute('href'), PHP_URL_PATH) === $path, 'Alias changed');
    }
    searchAssert($page->query('//select[@name="linked_service_option_id"]/option')->length === 7, 'Search shrinks linked-service choices');
    searchAssert($page->evaluate('string(//input[@name="q"]/@value)') === $query['q'], 'Search field not retained');
    $edit = searchPage($query + ['edit'=>3], $path);
    searchAssert($edit->evaluate('string(//input[@name="title"]/@value)') === 'Österreichische Ladehilfe', 'Edit does not load');
    searchAssert($edit->query('//select[@name="linked_service_option_id"]/option')->length === 6, 'Edit link choices');
}
$payload = '"><script>alert(1)</script>';
$page = searchPage(['q'=>$payload]);
searchAssert($page->evaluate('string(//input[@name="q"]/@value)') === $payload, 'Search text changed');
searchAssert($page->query('//script[not(@src)]')->length === 0, 'Search text injects script');
searchAssert((new OfferServiceSearch("\xff"))->query === '', 'Invalid UTF-8');
searchAssert(mb_strlen((new OfferServiceSearch(str_repeat('Ö', 300)))->query) === 240, 'Query bound');
$editor = json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Synthetische <b>Entladung</b> &amp; Aviso']]]]);
searchAssert((new OfferServiceSearch('ENTLADUNG aviso'))->matches(['description'=>$editor]), 'Editor content is not searched');
searchAssert(!(new OfferServiceSearch('paragraph'))->matches(['description'=>$editor]), 'Editor metadata must not match');

$_SERVER['REQUEST_METHOD'] = 'POST'; $_GET = $query;
$_POST = ['_csrf'=>'synthetic','title'=>'','service_type'=>'additional_service','price_mode'=>'absolute'];
try { (new OfferServicesSettingsService())->handle('/system/settings/services'); throw new RuntimeException('Missing validation redirect'); }
catch (LogicException $error) {
    parse_str((string)parse_url($error->getMessage(), PHP_URL_QUERY), $params);
    searchAssert(array_diff_assoc($query, $params) === [] && ($params['error'] ?? '') === 'title', 'Validation loses search');
}

// Actual isolated save/deactivate path: return URL retains the search and selectors.
foreach (['save','delete'] as $action) {
    $_SERVER['REQUEST_METHOD'] = 'POST'; $_GET = $query;
    $_POST = ['_csrf'=>'synthetic','custom_parameters_present'=>'1','action'=>$action,'id'=>3,'title'=>'Österreichische Ladehilfe',
        'service_type'=>'additional_service','category_codes'=>['ltl'],'sector_codes'=>['road'],
        'price_mode'=>'absolute','price_value'=>'8,50','is_active'=>'1'];
    try { (new OfferServicesSettingsService())->handle('/system/settings/services'); throw new RuntimeException('Missing redirect'); }
    catch (LogicException $error) {
        parse_str((string)parse_url($error->getMessage(), PHP_URL_QUERY), $params);
        searchAssert(array_diff_assoc($query, $params) === [], 'Save/deactivate loses search');
    }
    $row = $serviceOptionsPdo->query('SELECT * FROM offer_service_options WHERE id=3')->fetch();
    searchAssert((int)$row['is_active'] === ($action === 'save' ? 1 : 0), 'Catalog write mismatch');
}
echo "service search: combined filters, Unicode, editor text, literal input/XSS, links, full selection, save/reload, deactivate and catalog query count passed (auth boundary stubbed)\n";
