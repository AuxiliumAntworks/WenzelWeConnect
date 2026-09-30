<?php
declare(strict_types=1);
require __DIR__.'/offer_freight_spot_bootstrap.php';
require __DIR__.'/price_response_fixture.php';
$request = priceResponseFixture();
$request['payload']['relations'][] = array_replace($request['payload']['relations'][0], ['recipient_stops'=>[['country'=>'DE','zip'=>'10115','city'=>'Berlin']]]);
$response = App\Services\SpotPriceResponseService::prepare($request['payload'], ['response_price_mode'=>'total','response_price'=>'850','response_status'=>'answered']);
$request['payload'] = $response['payload'];
$request['dispatcher_price'] = $response['price'];
$rows = App\Services\SpotPriceRequestService::takeoverRows($request);
$html = App\Views\OfferFreightSpotRenderer::html(['spot_rows'=>$rows,'spot_show_unit_prices_pdf'=>true,'spot_show_ltl_relation_total_price_pdf'=>true]);
echo '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Gesamtpreisangebot</title><body style="font-family:Arial,sans-serif;max-width:800px;margin:24px auto;padding:0 16px">'.$html.'</body></html>';
