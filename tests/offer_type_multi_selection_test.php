<?php
declare(strict_types=1);
require __DIR__.'/support/offer_type_statistics_bootstrap.php';
use App\Services\OfferTypeStatisticsService as Statistics;
use App\Services\OfferTypeComparisonService as Comparison;
use App\Http\Controller\OfferTypeStatisticsController;
$assert = static function(bool $value,string $message): void { if (!$value) { throw new RuntimeException($message); } };
$pdo->exec('PRAGMA query_only=OFF');
$pdo->exec("INSERT INTO offers(id,customer_id,created_by,status,offer_date) VALUES
    (201,1,1,'accepted','2026-07-01'), (202,2,2,'rejected','2026-09-30 23:59:59'),
    (203,1,1,'accepted','2026-10-01'),
    (204,1,1,'accepted','2025-01-01'), (205,2,2,'rejected','2025-07-01'),
    (206,1,1,'accepted','2025-04-01');");
$pdo->exec('PRAGMA query_only=ON');
$input=['period'=>'quarters','from'=>'2026-01-01','quarters'=>['3','1','3'],'created_by'=>['2','1','2']];
$selection=Statistics::selection($input);
$assert($selection['quarters']===[1,3] && $selection['created_by']===['1','2'],'Deduplicate and sort both selections');
$assert(count($selection['ranges'])===2 && $selection['from']==='2026-01-01' && $selection['to']==='2026-09-30','Disjoint quarter boundaries');
$assert(Statistics::selection($selection)===$selection,'Normalized selection survives report validation');
$report=Statistics::report($pdo,$selection);
$assert($report['total']===12,'Q1 plus Q3 exclude April and October, retain final-day timestamp');
$assert($report['months']['2026-04']['general']['total']===0 && $report['months']['2026-07']['general']['total']===1,'Gap months are not counted');
$assert(Statistics::report($pdo,array_replace($input,['created_by'=>['1']]))['total']===8,'One selected creator');
$assert(Statistics::report($pdo,array_replace($input,['created_by'=>[]]))['total']===12,'Empty creator list means all');
$assert(Statistics::report($pdo,array_replace($input,['customer_id'=>'2']))['total']===4,'Customer filter intersects union of creators and quarters');
$trend=Statistics::yearlyTrend($pdo,$selection);
$assert(count($trend['months'])===12 && $trend['months']['2026-04']['freight_spot']['accepted']===1 && $trend['months']['2026-10']['general']['accepted']===1,'Annual chart still includes full year');
$reference=Comparison::selection(['compare'=>'previous_year'],$selection);
$assert($reference['selection']['quarters']===[1,3] && $reference['selection']['created_by']===['1','2'],'Previous-year comparison preserves both multi selections');
$assert(Statistics::report($pdo,$reference['selection'])['total']===2,'Prior-year gap quarter excluded');
$custom=Comparison::selection(['compare'=>'custom','compare_from'=>'2025-01-01','compare_to'=>'2025-12-31'],$selection);
$assert($custom['selection']['quarters']===[] && Statistics::report($pdo,$custom['selection'])['total']===3,'Explicit custom comparison remains continuous');
$removed=Statistics::selection($selection+['preset'=>'q1']);
$assert($removed['quarters']===[3],'Quarter button removes selected quarter');
$added=Statistics::selection($removed+['preset'=>'q4']);
$assert($added['quarters']===[3,4],'Quarter button adds another quarter');
$cleared=Statistics::selection($removed+['preset'=>'q3']);
$assert($cleared['quarters']===[] && $cleared['period']==='year' && $cleared['to']==='2026-12-31','Removing last quarter returns whole year');
$half=Statistics::selection($selection+['preset'=>'h2']);
$assert($half['quarters']===[3,4],'Half-year replaces selected quarter set');
$otherYear=Statistics::selection($selection+['preset'=>'previous_year']);
$assert($otherYear['quarters']===[1,3] && $otherYear['created_by']===['1','2'],'Year switching retains both sets');
$free=Statistics::selection(array_replace($selection,['period'=>'custom','from'=>'2026-04-01','to'=>'2026-04-30']));
$assert($free['quarters']===[] && Statistics::report($pdo,$free)['total']===1,'Switching to custom dates clears disjoint selection');
foreach ([['quarters'=>'1'],['quarters'=>[0]],['quarters'=>['1 OR 1=1']],['quarters'=>[[1]]],['created_by'=>[['1']]],['created_by'=>['']],['created_by'=>['1 OR 1=1']],['customer_id'=>['1']]] as $bad) {
    try { Statistics::selection(array_replace($input,$bad)); throw new RuntimeException('Bad multi selection accepted'); } catch (InvalidArgumentException) {}
}
$_GET=$input+['compare'=>'previous_year'];
$html=(new OfferTypeStatisticsController())->index();
$assert(str_contains($html,'Q1 + Q3 / 2026') && str_contains($html,'Q1 + Q3 / 2025'),'Disjoint cohorts clearly labelled in report and comparison');
$assert(str_contains($html,'name="created_by[]"') && substr_count($html,'name="quarters[]"')===2,'Form preserves array state');
$_GET=array_replace($input,['created_by'=>['1','999']]);
$html=(new OfferTypeStatisticsController())->index();
$assert(http_response_code()===422 && !str_contains($html,'data-offer-type-total'),'Every selected creator is authorized against available options');
echo "offer type multi selection tests passed\n";
