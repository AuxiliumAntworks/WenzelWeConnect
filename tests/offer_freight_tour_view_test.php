<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_spot_bootstrap.php';
if (!function_exists('selected')) {
    function selected(mixed $actual, mixed $expected): string { return (string)$actual === (string)$expected ? ' selected' : ''; }
}
if (!function_exists('checked')) {
    function checked(bool $value): string { return $value ? ' checked' : ''; }
}
function tourViewCheck(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
$view = new App\Views\ViewRenderer();
$countryOptions = ['AT'=>'Österreich', 'DE'=>'Deutschland'];
$tour = ['title'=>'Testtour', 'start_location'=>'Wenzel <Werndorf>', 'end_location'=>'Wenzel Graz', 'rate'=>'85', 'unit'=>'hour',
    'loading'=>[['kind'=>'address', 'country'=>'AT', 'address'=>'Testlager <Süd>']],
    'unloading'=>[['kind'=>'area', 'country'=>'DE', 'area'=>'PLZ 80–89']]];
foreach (['empty'=>[], 'saved'=>[$tour]] as $case=>$tours) {
    $html = $view->render('offers/spot/tours', ['blockData'=>['spot_tours'=>$tours], 'countryOptions'=>$countryOptions]);
    $count = count($tours) + 1; // Includes the always-rendered template for a new tour.
    tourViewCheck(substr_count($html, 'data-tour-side="loading"') === $count, $case.': loading section missing');
    tourViewCheck(substr_count($html, 'data-tour-side="unloading"') === $count, $case.': unloading section missing');
    tourViewCheck(substr_count($html, 'data-editorjs="off" data-plain-text="1"') === ($tours ? 1 : 0), $case.': saved stops and new-stop templates must retain plain-text addresses');
    foreach (['name','street','zip','city'] as $field) tourViewCheck(substr_count($html, '['.$field.']') === $count * 2 + 1, 'Structured address fields in saved rows and templates.');
    tourViewCheck(substr_count($html, 'data-tour-quote ') === $count, $case.': quote must occur once per tour');
    tourViewCheck(substr_count($html, 'class="w-tour-flag"') === $count * count(App\Services\OfferFreightTourService::FLAGS), $case.': flags must not repeat for each side');
    tourViewCheck(str_contains($html, 'spot_tours[__TOUR__][rate]'), $case.': new-tour template missing');
    tourViewCheck(substr_count($html, '[start_location]') === $count && substr_count($html, '[end_location]') === $count, 'Endpoint fields exist for new and saved tours.');
    foreach (array_merge(array_keys($tours), ['__TOUR__']) as $index) {
        $prefix = 'name="spot_tours['.$index.']';
        $start = strpos($html, $prefix.'[start_location]');
        $end = strpos($html, $prefix.'[end_location]');
        foreach (['title', 'loading][0][kind', 'unloading][0][kind'] as $field) {
            $position = strpos($html, $prefix.'['.$field.']');
            tourViewCheck($start !== false && $position !== false && $end !== false && $start < $position && $position < $end, $case.': endpoints must surround '.$field.' for tour '.$index);
        }
        foreach (array_merge(array_keys(App\Services\OfferFreightTourService::FLAGS), ['rate', 'unit', 'start_at', 'end_at', 'description']) as $field) {
            $position = strpos($html, $prefix.'['.$field.']');
            tourViewCheck($position !== false && $end < $position, $case.': end must precede '.$field);
        }
    }
    if ($tours) {
        tourViewCheck(str_contains($html, 'Wenzel &lt;Werndorf&gt;') && str_contains($html, 'Wenzel Graz'), 'Saved endpoints are escaped.');
        tourViewCheck(str_contains($html, 'spot_tours[0][loading][0][address]'), 'Saved loading field missing');
        tourViewCheck(str_contains($html, 'spot_tours[0][unloading][0][area]'), 'Saved unloading field missing');
        tourViewCheck(str_contains($html, 'Testlager &lt;Süd&gt;'), 'Address must be escaped');
    }
}
echo "Tour editor views: empty and saved tours, both stop sections and single tariff/flag output passed.\n";

foreach (['complete'=>['start_location'=>'Start <Nord>', 'end_location'=>'Ende <Süd>'], 'legacy'=>[]] as $case=>$endpoints) {
    $data = ['spot_tours'=>[array_merge($tour, $endpoints, ['description'=>'Letzte Tourinformation', 'start_at'=>'2026-09-24T08:00', 'end_at'=>'2026-09-24T09:00'])]];
    if ($case === 'legacy') {
        unset($data['spot_tours'][0]['start_location'], $data['spot_tours'][0]['end_location']);
    }
    foreach (['html', 'plain'] as $format) {
        $output = App\Views\OfferFreightSpotRenderer::$format($data);
        $start = strpos($output, 'Startpunkt');
        $end = strpos($output, 'Endpunkt');
        foreach (['Ladestelle', 'Entladestelle'] as $detail) {
            $position = strpos($output, $detail);
            tourViewCheck($start !== false && $position !== false && $end !== false && $start < $position && $position < $end, $case.': '.$format.' endpoints must surround '.$detail);
        }
        foreach (['Tarif', 'Letzte Tourinformation'] as $detail) {
            $position = strpos($output, $detail);
            tourViewCheck($position !== false && $end < $position, $case.': '.$format.' end must precede '.$detail);
        }
        if ($format === 'html') {
            tourViewCheck(str_contains($output, 'page-break-inside:avoid;'), 'A complete tour should move together when it fits on the next PDF page.');
            tourViewCheck(strpos($output, 'Gesamtpreis Tour') > $end, 'End precedes total price.');
            $document = new DOMDocument();
            @$document->loadHTML('<?xml encoding="UTF-8">'.$output);
            $xpath = new DOMXPath($document);
            $headers = $xpath->query('//thead/tr/th');
            tourViewCheck($headers->length === 3, 'Three tariff column headings.');
            $headerTable = $headers->item(0)->parentNode->parentNode->parentNode;
            tourViewCheck(str_contains($headerTable->getAttribute('style'), 'border-bottom:0.2mm solid #cbd2da;'), 'PDF simpleTables requires a table-level divider below headings.');
            $routeTables = $xpath->query('//table[contains(@style, "border-left:0.2mm solid #cbd2da;")]');
            tourViewCheck($routeTables->length === 3, 'Start, stops and end have left vertical lines.');
            foreach ($routeTables as $routeTable) {
                tourViewCheck(!preg_match('/(?:^|;)border(?:-top|-right|-bottom)?:/', $routeTable->getAttribute('style')), 'Route blocks must not have surrounding frames.');
            }
            foreach ($headers as $index => $heading) {
                $style = $heading->getAttribute('style');
                tourViewCheck(str_contains($style, 'vertical-align:bottom;'), 'Headings share baseline alignment.');
                $bodyCell = $xpath->query('ancestor::table/following-sibling::table[1]/tbody/tr[1]/td', $heading)->item($index);
                foreach ($index === 0 ? ['padding-left:0;'] : ($index === 2 ? ['text-align:right;', 'padding-right:0;'] : ['padding:5px 7px;']) as $alignment) {
                    tourViewCheck(str_contains($style, $alignment), 'Heading alignment matches its column.');
                    if ($index !== 1) tourViewCheck(str_contains($bodyCell->getAttribute('style'), $alignment), 'Header and value edges align.');
                }
            }
            tourViewCheck($case === 'legacy' ? substr_count($output, 'Nicht angegeben') === 2 : str_contains($output, 'Start &lt;Nord&gt;') && str_contains($output, 'Ende &lt;Süd&gt;'), 'Endpoint escaping and legacy fallback remain intact.');
        }
    }
}
echo "Tour endpoints surround loading/unloading stops before tariff and other details.\n";
