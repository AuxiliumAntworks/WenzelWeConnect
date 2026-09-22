<?php
declare(strict_types=1);
require __DIR__.'/support/offer_type_statistics_bootstrap.php';
use App\Services\OfferTypeStatisticsService as Statistics;
use App\Http\Controller\OfferTypeStatisticsController;
use App\Auth\Auth;
$assert = static function(bool $value,string $message): void { if (!$value) { throw new RuntimeException($message); } };
$currentYear = (new DateTimeImmutable('today', new DateTimeZone('Europe/Vienna')))->format('Y');
$defaults = Statistics::selection([]);
$assert($defaults['period']==='year' && $defaults['from']===$currentYear.'-01-01' && $defaults['to']===$currentYear.'-12-31', 'Default selects the complete current calendar year in Vienna');
$assert(Statistics::selection(['created_by'=>'1'])['to']===$currentYear.'-12-31', 'Person filter alone preserves full-year default');
$expectedPresets = [
    'previous_year'=>[(int)$currentYear-1,'01-01','12-31'], 'current_year'=>[$currentYear,'01-01','12-31'],
    'q1'=>[$currentYear,'01-01','03-31'], 'q2'=>[$currentYear,'04-01','06-30'],
    'q3'=>[$currentYear,'07-01','09-30'], 'q4'=>[$currentYear,'10-01','12-31'],
    'h1'=>[$currentYear,'01-01','06-30'], 'h2'=>[$currentYear,'07-01','12-31'],
];
foreach ($expectedPresets as $preset=>[$year,$from,$to]) {
    $chosen = Statistics::selection(['preset'=>$preset,'from'=>$currentYear.'-01-01','to'=>$currentYear.'-12-31','period'=>'custom','created_by'=>'1','customer_id'=>'2']);
    $assert($chosen['from']===$year.'-'.$from && $chosen['to']===$year.'-'.$to,'Preset boundaries: '.$preset);
    $assert($chosen['created_by']===['1'] && $chosen['customer_id']==='2','Presets preserve other filters');
    $assert(Statistics::selection($chosen)===$chosen,'Preset remains stable at query boundary');
}
$previous = Statistics::selection(['preset'=>'previous_year']);
$q1 = Statistics::selection($previous+['preset'=>'q1']);
$assert($q1['from']===((int)$currentYear-1).'-01-01' && $q1['to']===((int)$currentYear-1).'-03-31','Q1 combines with previous year');
$half = Statistics::selection($q1+['preset'=>'h2']);
$assert($half['from']===((int)$currentYear-1).'-07-01' && $half['to']===((int)$currentYear-1).'-12-31','Half-year retains selected year');
$switched = Statistics::selection($half+['preset'=>'current_year']);
$assert($switched['from']===$currentYear.'-07-01' && $switched['to']===$currentYear.'-12-31','Changing year retains half-year');
$full = Statistics::selection($switched+['preset'=>'full_year']);
$assert($full['from']===$currentYear.'-01-01' && $full['to']===$currentYear.'-12-31','Whole-year button clears partial selection');
$leap = Statistics::selection(['from'=>'2024-02-29','to'=>'2024-02-29','preset'=>'q1']);
$assert($leap['from']==='2024-01-01' && $leap['to']==='2024-03-31','Explicit historical year retained');
foreach (['unknown', [], null] as $preset) {
    try { Statistics::selection(['preset'=>$preset]); throw new RuntimeException('Invalid preset accepted'); } catch (InvalidArgumentException) {}
}
$input = ['from'=>'2026-01-01','to'=>'2026-03-31'];
$r = Statistics::report($pdo,$input);
$assert($r['total']===10 && $r['assignments']===11 && $r['multiple']===1,'Unique offers versus deduplicated category memberships; date boundaries and hidden offers');
$assert($r['categories']['sea_freight']['total']===2 && $r['categories']['intermodal_route']['total']===2,'Config kind, deleted library fallback, duplicate blocks and multiple categories');
$assert($r['categories']['general']['total']===3,'General fallback only without special kinds, also no/disabled blocks');
$assert($r['categories']['freight_spot']['total']===3,'Disabled spot block and date/hidden exclusions');
$assert($r['totals']['sent']===5 && $r['totals']['accepted']===2,'Sent timestamp independent from current status and decision timestamps');
$assert($r['totals']['other']===2 && $r['totals']['open']===1 && $r['totals']['cancelled']===1 && $r['totals']['expired']===1,'All states accounted for');
$assert($r['categories']['freight_spot']['reasons']===['Keine Rückmeldung'=>1,'Historisch <Grund>'=>1,'Ohne Angabe'=>1],'Inactive, snapshot and missing rejection reasons');
$assert(Statistics::rate($r['totals'])===40.0 && Statistics::rate($r['totals'],true)===40.0,'Both rate formulas');
$assert(Statistics::rate($r['categories']['sea_freight'],true)===200.0,'No silent cap for accepted without sent timestamp');
$assert(Statistics::rate($r['categories']['general'])===null && Statistics::rate($r['categories']['general'],true)===null,'Undefined rates stay null');
$assert(array_keys($r['months'])===['2026-01','2026-02','2026-03'] && Statistics::rate($r['months']['2026-02']['sea_freight'])===null,'Empty decision months retained as gaps');
$trend = Statistics::yearlyTrend($pdo, ['from'=>'2026-03-15','to'=>'2026-03-20']);
$assert($trend['year']==='2026' && count($trend['months'])===12 && array_key_first($trend['months'])==='2026-01' && array_key_last($trend['months'])==='2026-12','Trend always spans January through December');
$assert($trend['months']['2026-01']['sea_freight']['accepted']===1 && $trend['months']['2026-04']['freight_spot']['accepted']===1,'Trend includes actual data outside the selected period');
$assert(Statistics::rate($trend['months']['2026-12']['freight_spot'])===null,'Empty months retain undefined rates');
$filteredTrend = Statistics::yearlyTrend($pdo, $input+['created_by'=>'2','customer_id'=>'2']);
$assert($filteredTrend['months']['2026-01']['sea_freight']['total']===0 && $filteredTrend['months']['2026-02']['warehouse_logistics']['total']===1,'Year trend preserves customer and creator filters');
$assert(Statistics::yearlyTrend($pdo, ['from'=>'2025-12-01','to'=>'2026-02-01'])['year']==='2025','Cross-year selection uses year of start date');
foreach ($r['categories'] as $key=>$category) {
    $assert(array_sum(array_intersect_key($category,Statistics::STATUSES))===$category['total'],'Status buckets reconcile');
    $assert(array_sum(array_map(static fn($month)=>$month[$key]['total'],$r['months']))===$category['total'],'Months reconcile');
    $assert(array_sum($category['reasons'])===$category['rejected'],'Reasons reconcile');
}
$assert(Statistics::report($pdo,$input+['created_by'=>'2'])['total']===3,'Creator filter');
$assert(Statistics::report($pdo,$input+['customer_id'=>'1'])['total']===6,'Customer filter without dropping orphaned offers from unfiltered total');
$assert(Statistics::report($pdo,$input+['created_by'=>'2','customer_id'=>'1'])['total']===0,'Combined filter');
foreach (['month'=>['2024-02-01','2024-02-29'],'quarter'=>['2024-01-01','2024-03-31'],'year'=>['2024-01-01','2024-12-31']] as $period=>$bounds) {
    $s=Statistics::selection(['period'=>$period,'from'=>'2024-02-29','to'=>'2020-01-01']);
    $assert([$s['from'],$s['to']]===$bounds,'Full calendar periods ignore custom end');
}
$assert(Statistics::selection(['period'=>'quarter','from'=>'2026-12-15'])['end']==='2027-01-01','Quarter across year boundary');
foreach ([['from'=>'2026-02-30'],['to'=>'2025-01-01'],['period'=>[]],['from'=>[]],['created_by'=>'1 OR 1=1'],['customer_id'=>[]],['created_by'=>'-1'],['from'=>'2000-01-01','to'=>'2026-01-01']] as $bad) {
    try { Statistics::selection(array_replace($input,$bad)); throw new RuntimeException('Invalid input accepted'); } catch (InvalidArgumentException) {}
}
foreach (['offers.view','offers.analytics'] as $denied) {
    Auth::$allowed=array_values(array_diff(['offers.view','offers.analytics'],[$denied]));
    try { (new OfferTypeStatisticsController())->index(); throw new RuntimeException('Unauthorized report'); } catch (RuntimeException $e) { $assert($e->getCode()===403,'Both route permissions enforced by controller'); }
}
Auth::$allowed=['offers.view','offers.analytics'];
$_GET=[];
$html=(new OfferTypeStatisticsController())->index();
$assert(str_contains($html, 'value="year" selected') && str_contains($html, 'value="'.$currentYear.'-01-01"') && str_contains($html, 'value="'.$currentYear.'-12-31"'), 'Initial page and reset show full current year');
$_GET=$input;
$html=(new OfferTypeStatisticsController())->index();
$assert(str_contains($html,'data-offer-type-total>10') && str_contains($html,'Historisch &lt;Grund&gt;') && str_contains($html,'Max &lt;Test&gt;'),'Rendered totals and escaped data');
$assert(str_contains($html,'ots-donut') && str_contains($html,'ots-stack') && str_contains($html,'ots-line') && str_contains($html,'ots-track'),'All four charts rendered');
$_GET=$input+['created_by'=>'999'];
$html=(new OfferTypeStatisticsController())->index();
$assert(http_response_code()===422 && !str_contains($html,'data-offer-type-total'),'Unavailable filter does not silently display All');
$_GET=['from'=>'broken'];
$html=(new OfferTypeStatisticsController())->index();
$assert(http_response_code()===422 && str_contains($html,'role="alert"') && !str_contains($html,'data-offer-type-total'),'Invalid filter does not show fallback report');
$_GET=['from'=>'2020-01-01','to'=>'2020-03-31'];
$html=(new OfferTypeStatisticsController())->index();
$assert(str_contains($html,'Keine Angebote im gewählten Zeitraum.') && !str_contains($html,'NAN') && !str_contains($html,'INF'),'Empty report renders safely');
$routes=file_get_contents(__DIR__.'/../app/Http/routes.php');
$assert(str_contains($routes,"'/system/offers/statistik', [\\App\\Http\\Controller\\OfferTypeStatisticsController::class, 'index'], ['offers.view','offers.analytics']"),'Declarative route with explicit access rules');
echo "offer type statistics tests passed\n";
