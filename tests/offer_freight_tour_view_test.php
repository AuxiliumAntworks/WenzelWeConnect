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
        foreach (['title', 'rate', 'unit', 'start_at', 'end_at', 'description'] as $field) {
            $position = strpos($html, $prefix.'['.$field.']');
            tourViewCheck($start !== false && $position !== false && $end !== false && $start < $position && $position < $end, $case.': endpoints must surround '.$field.' for tour '.$index);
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
        foreach (['Ladestelle', 'Entladestelle', 'Tarif', 'Letzte Tourinformation'] as $detail) {
            $position = strpos($output, $detail);
            tourViewCheck($start !== false && $position !== false && $end !== false && $start < $position && $position < $end, $case.': '.$format.' endpoints must surround '.$detail);
        }
        if ($format === 'html') {
            tourViewCheck(strpos($output, 'Gesamtpreis Tour') < $end, 'End follows total price.');
            tourViewCheck($case === 'legacy' ? substr_count($output, 'Nicht angegeben') === 2 : str_contains($output, 'Start &lt;Nord&gt;') && str_contains($output, 'Ende &lt;Süd&gt;'), 'Endpoint escaping and legacy fallback remain intact.');
        }
    }
}
echo "Tour endpoints surround editor fields and offer output.\n";
