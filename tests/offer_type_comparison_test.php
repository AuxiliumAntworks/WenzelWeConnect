<?php
declare(strict_types=1);
require __DIR__.'/support/offer_type_statistics_bootstrap.php';
use App\Services\OfferTypeStatisticsService as Statistics;
use App\Services\OfferTypeComparisonService as Comparison;
use App\Http\Controller\OfferTypeStatisticsController;
$assert = static function(bool $value,string $message): void { if (!$value) { throw new RuntimeException($message); } };
$pdo->exec('PRAGMA query_only=OFF');
$pdo->exec("INSERT INTO offers(id,customer_id,created_by,status,offer_date,sent_at) VALUES
    (101,1,1,'accepted','2025-01-01','2025-01-01'),
    (102,2,2,'rejected','2025-03-31','2025-03-31'),
    (103,1,1,'rejected','2025-02-10',NULL);
    INSERT INTO offer_block_instances VALUES
    (101,101,NULL,'sea.freight',NULL,NULL,1),
    (102,102,NULL,'sea.freight',NULL,NULL,1),
    (103,103,NULL,'freight.spot',NULL,NULL,1);");
$pdo->exec('PRAGMA query_only=ON');
$primary = Statistics::selection(['from'=>'2026-01-01','to'=>'2026-03-31']);
$comparison = Comparison::selection(['compare'=>'previous_year'],$primary);
$assert($comparison['selection']['from']==='2025-01-01' && $comparison['selection']['to']==='2025-03-31','Q1 prior-year boundaries');
$current=Statistics::report($pdo,$primary);
$reference=Statistics::report($pdo,$comparison['selection']);
$assert($reference['total']===3 && $current['total']===10,'Independent cohorts, no overlap or duplicate inflation');
$metrics=Comparison::metrics($current['totals'],$reference['totals']);
$assert($metrics['total']['delta']===7 && abs($metrics['total']['relative']-233.333333)<0.0001,'Count delta and percentage use comparison denominator');
$assert(abs($metrics['success_rate']['delta']-6.666667)<0.0001 && $metrics['success_rate']['relative']===null,'Rate differences use percentage points');
$reverse=Comparison::metrics($reference['totals'],$current['totals']);
$assert($reverse['total']['delta']===-7,'Signed decreases');
$empty=Statistics::report($pdo,Statistics::selection(['from'=>'2020-01-01','to'=>'2020-03-31']));
$metrics=Comparison::metrics($current['totals'],$empty['totals']);
$assert($metrics['total']['delta']===10 && $metrics['total']['relative']===null && $metrics['success_rate']['delta']===null,'Zero comparison and undefined rates are not infinite or zero');
foreach ([['2024-02-01','2024-02-29','2023-02-01','2023-02-28'],['2025-02-01','2025-02-28','2024-02-01','2024-02-29']] as [$from,$to,$expectedFrom,$expectedTo]) {
    $c=Comparison::selection(['compare'=>'previous_year'],Statistics::selection(['from'=>$from,'to'=>$to]));
    $assert($c['selection']['from']===$expectedFrom && $c['selection']['to']===$expectedTo,'Calendar month ends across leap years');
}
$filtered = Statistics::selection(['from'=>'2026-01-01','to'=>'2026-03-31','created_by'=>'1','customer_id'=>'1']);
$c=Comparison::selection(['compare'=>'custom','compare_from'=>'2025-01-01','compare_to'=>'2025-12-31'],$filtered);
$assert($c['selection']['created_by']===['1'] && $c['selection']['customer_id']==='1' && Statistics::report($pdo,$c['selection'])['total']===2,'Both scopes preserved on custom comparison');
foreach ([['compare'=>[]],['compare'=>'invalid'],['compare'=>'custom','compare_from'=>'2025-02-30'],['compare'=>'custom','compare_to'=>[]],['compare'=>'custom','compare_from'=>'2027-01-01','compare_to'=>'2020-01-01']] as $bad) {
    try { Comparison::selection($bad,$primary); throw new RuntimeException('Bad comparison accepted'); } catch (InvalidArgumentException) {}
}
$_GET=['from'=>'2026-01-01','to'=>'2026-03-31','compare'=>'previous_year'];
$html=(new OfferTypeStatisticsController())->index();
$assert(str_contains($html,'data-offer-comparison') && str_contains($html,'2025-01-01 – 2025-03-31') && str_contains($html,'+233,3 %'),'Controller renders comparison and deltas');
$_GET['compare']='none';
$html=(new OfferTypeStatisticsController())->index();
$assert(!str_contains($html,'data-offer-comparison'),'Comparison can be disabled');
$_GET=['from'=>'2026-01-01','to'=>'2026-03-31','compare'=>'custom','compare_from'=>'broken'];
$html=(new OfferTypeStatisticsController())->index();
$assert(http_response_code()===422 && !str_contains($html,'data-offer-comparison') && !str_contains($html,'data-offer-type-total'),'Invalid comparison shows no misleading partial report');
echo "offer type comparison tests passed\n";
