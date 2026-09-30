<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require __DIR__.'/support/price_response_fixture.php';
use App\Services\SpotPriceResponseService as S;
use App\Services\SpotPriceRequestService as R;
use App\Services\SpotPriceRequestRenderer;
function expectPrice(mixed $actual, mixed $expected): void { if ($actual !== $expected) throw new RuntimeException(var_export([$actual,$expected], true)); }
function rejectsPrice(callable $action): void { try { $action(); } catch (InvalidArgumentException) { return; } throw new RuntimeException('Invalid price accepted'); }
function selected(mixed $a, mixed $b): string { return (string)$a === (string)$b ? ' selected' : ''; }
function current_user_id(): int { return 1; }
$pdo = new PDO('sqlite::memory:');
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
$request = priceResponseFixture();
$payload = $request['payload'];
$post = ['response_price_mode'=>'total','response_position_prices'=>['0.0'=>'10,50','0.1'=>'20,00'], 'response_price'=>'9999', 'response_status'=>'answered'];
$result = S::prepare($payload, $post);
expectPrice($result['price'], '81,00 EUR');
expectPrice($payload['relations'][0]['positions'][0]['price'], '999');
expectPrice($result['payload']['relations'][0]['positions'][0]['price'], '10,50');
$own = ['response_price'=>$result['price'], 'response_data_json'=>json_encode($result['payload']), 'response_status'=>'answered', 'user_id'=>1, 'name'=>'Test'];
$form = S::formData($request, $own);
expectPrice($form['mode'], 'total'); expectPrice($form['rows'][1]['price'], '20,00');
expectPrice(S::formData($request, [])['rows'][0]['price'], '');
expectPrice(S::formData($request, [])['mode'], 'positions');
expectPrice(S::formData($request, ['response_price'=>'123','response_data_json'=>json_encode($payload)])['rows'][0]['price'], '');
expectPrice(S::formData($request, ['response_price'=>'123'])['mode'], 'total');
expectPrice(S::prepare($payload, ['response_price'=>'1.234,56 EUR'])['price'], '1.234,56 EUR');
expectPrice(S::prepare($payload, ['response_price_mode'=>'total','response_position_prices'=>['0.0'=>'0']])['price'], '0,00 EUR');
expectPrice(S::prepare($payload, ['response_price_mode'=>'total','response_position_prices'=>['0.0'=>'10']])['price'], '20,00 EUR');
$post['response_price_mode']='positions';
expectPrice(S::prepare($payload,$post)['price'], '81,00 EUR');
expectPrice(S::prepare(priceResponseFixture('piecegut')['payload'],$post)['price'], '81,00 EUR');
expectPrice(S::prepare(priceResponseFixture('ftl')['payload'], ['response_price_mode'=>'total','response_position_prices'=>['0.0'=>'100 CHF','1.0'=>'200 CHF']])['price'], '800,00 CHF');
expectPrice(S::prepare(['type'=>'ftl','quantity'=>'3'], ['response_price_mode'=>'total','response_position_prices'=>['0.0'=>'50']])['price'], '150,00 EUR');
expectPrice(S::prepare($payload,['response_price_mode'=>'positions','response_position_prices'=>['0.0'=>'10'],'response_note'=>'Entwurf'])['price'], '');
rejectsPrice(fn()=>S::prepare($payload, ['response_price_mode'=>'positions','response_status'=>'answered','response_position_prices'=>['0.0'=>'10']]));
foreach (['-1','abc','1,2,3'] as $bad) rejectsPrice(fn()=>S::prepare($payload,['response_price'=>$bad]));
rejectsPrice(fn()=>S::prepare($payload,['response_position_prices'=>['0.0'=>'1 USD','0.1'=>'2 EUR']]));
rejectsPrice(fn()=>S::prepare($payload,['response_fingerprint'=>'outdated']));
rejectsPrice(fn()=>S::requestedMode([])); rejectsPrice(fn()=>S::requestedMode(['spot_request_price_mode'=>'']));
expectPrice(S::requestedMode(['spot_request_price_mode'=>'total']), 'total');
$_POST=['spot_request_type'=>'ltl','spot_request_price_mode'=>'total','spot_request_ltl_relations'=>$payload['relations']];
$roundtrip=R::payloadFromPost([]);
expectPrice($roundtrip['requested_price_mode'],'total');
expectPrice($roundtrip['relations'][0]['sender_stops'][0]['loading_schedule_hint'], "Montag: 08:00–12:00 Uhr\nTor 2");
unset($_POST['spot_request_price_mode']); expectPrice(R::payloadFromPost($roundtrip)['requested_price_mode'],'total');
$html=SpotPriceRequestRenderer::dispatchersPanelHtml(['dispatchers'=>[$own]]);
expectPrice(str_contains($html,'Gesamtpreis: 81,00 EUR'),true);
expectPrice(str_contains($html,'Position 1.1:'),false);
$own['response_data_json']=json_encode(S::prepare($payload,$post)['payload']);
$html=SpotPriceRequestRenderer::dispatchersPanelHtml(['dispatchers'=>[$own]]);
expectPrice(str_contains($html,'Position 1.1: 2 × 10,50'),true);
$request['dispatchers']=[$own];
$html=SpotPriceRequestRenderer::responsePanelHtml($request);
expectPrice(str_contains($html,'value="positions" selected'),true);
echo "spot price response tests passed\n";
