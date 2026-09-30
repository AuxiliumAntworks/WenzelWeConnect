<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_spot_bootstrap.php';
require __DIR__.'/support/price_response_fixture.php';
use App\Services\SpotPriceResponseService as Response;
use App\Services\SpotPriceRequestService as Request;
use App\Services\SpotPriceOfferTransferService as Transfer;
use App\Services\OfferFreightSpotService as Spot;
use App\Services\SpotPricePackageService as Package;
use App\Views\OfferFreightSpotRenderer as Renderer;
function checkTransfer(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
foreach (['ltl','piecegut','ftl'] as $type) {
    $request = priceResponseFixture($type);
    if ($type !== 'ftl') $request['payload']['relations'][] = array_replace($request['payload']['relations'][0], ['recipient_zip'=>'12345']);
    $result = Response::prepare($request['payload'], ['response_price_mode'=>'total','response_price'=>'1234,57 CHF','response_status'=>'answered']);
    $answer = ['user_id'=>7,'name'=>'Disponent','response_status'=>'answered','response_price'=>$result['price'],'response_data_json'=>json_encode($result['payload'])];
    $request['dispatchers'] = [$answer];
    checkTransfer(count(Transfer::answers($request)) === 1, 'Answer missing');
    $selected = Transfer::select($request, 7);
    $rows = Request::takeoverRows($selected);
    checkTransfer(count($rows) === ($type === 'ftl' ? 2 : 4), 'Transport rows lost');
    checkTransfer(count(array_unique(array_column($rows, 'price_package'))) === 1, 'Package split');
    checkTransfer(abs(array_sum(array_map([Spot::class,'totalPrice'], $rows)) - 1234.57) < 0.001, 'Total multiplied or lost');
    // Persist -> form groups -> POST -> normalize, including multiple relations.
    $saved = Spot::normalizeRows(json_decode(json_encode($rows), true));
    $groups = $type === 'ftl' ? Spot::ftlGroups($saved) : Spot::ltlGroups($saved);
    $post = [$type === 'ftl' ? 'spot_ftl_relations' : 'spot_ltl_relations' => $groups];
    $saved = Spot::rowsFromPost($post, ['EUR'=>'Europalette']);
    checkTransfer(count(Package::summaries($saved)) === 1, 'Package lost on save');
    foreach ([false,true] as $prices) foreach ([false,true] as $totals) {
        $data = ['spot_rows'=>$saved, 'spot_pdf_price_settings_v2'=>true,'spot_show_ltl_unit_prices_pdf'=>$prices,'spot_show_ftl_unit_prices_pdf'=>$prices,
            'spot_pdf_total_settings_v1'=>true,'spot_show_ltl_total_price_pdf'=>$totals,'spot_show_ftl_total_price_pdf'=>$totals,'spot_show_ltl_relation_total_price_pdf'=>true];
        foreach ([Renderer::html($data), Renderer::plain($data)] as $output) {
            checkTransfer(substr_count($output,'1.234,57 CHF') === 1, 'Binding total not shown exactly once');
            checkTransfer(!str_contains($output,'Gesamtpreis der Relation'), 'Partial relation price leaked');
            checkTransfer(!str_contains($output,'>Einzelpreis</th>'), 'Internal price column leaked');
            checkTransfer(str_contains($output,'keine Einzelbeauftragung'), 'Package condition missing');
        }
        // Captured tenant PDF must preserve the same behavior.
        $prepared = (new App\Tenancy\TenantOfferPdfFreightSpot())->prepare([], $data);
        checkTransfer(str_contains(Renderer::html($prepared), '1.234,57 CHF'), 'Captured PDF lost package');
    }
    $positions = Response::prepare($request['payload'], ['response_price_mode'=>'positions','response_position_prices'=>array_fill_keys(array_column(Response::rows(Response::payload($request['payload'])), 'key'), '17,23'),'response_status'=>'answered']);
    $request['dispatchers'][0]['response_data_json'] = json_encode($positions['payload']);
    $request['dispatchers'][0]['response_price'] = $positions['price'];
    $positionRows = Request::takeoverRows(Transfer::select($request,7));
    checkTransfer(empty($positionRows[0]['price_package']), 'Positions response turned into package');
    checkTransfer(str_contains(Renderer::html(['spot_rows'=>$positionRows,'spot_show_unit_prices_pdf'=>true]), '17,23 EUR'), 'Normal position prices hidden');
    // A separate normal relation must remain independently priced alongside a package.
    $mixed = Renderer::html(['spot_rows'=>array_merge($saved,$positionRows),'spot_show_unit_prices_pdf'=>true]);
    checkTransfer(str_contains($mixed,'17,23 EUR') && substr_count($mixed,'1.234,57 CHF') === 1, 'Mixed offer changed');
    $request['payload']['relations'][0]['quantity']='99';
    checkTransfer(Transfer::answers($request) === [], 'Stale answer accepted');
    try { Transfer::select($request,7); throw new RuntimeException('Stale answer selected'); } catch (InvalidArgumentException) {}
    try { Transfer::select($request,999); throw new RuntimeException('Foreign answer selected'); } catch (InvalidArgumentException) {}
}
echo "spot price offer transfer tests passed\n";
